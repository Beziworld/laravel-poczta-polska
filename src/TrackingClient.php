<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Beziworld\PocztaPolska\Data\TrackedShipment;
use Beziworld\PocztaPolska\Exceptions\AuthenticationFailed;
use Beziworld\PocztaPolska\Exceptions\ConnectionFailed;
use Beziworld\PocztaPolska\Exceptions\TrackingException;
use Beziworld\PocztaPolska\Support\HttpLogger;
use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Client of the public "Śledzenie przesyłek" tracking web service.
 *
 * Requests are SOAP 1.1 authenticated with a WS-Security UsernameToken.
 * Without own credentials the public account published by Poczta Polska
 * (sledzeniepp / PPSA) is used; it is intended for development and
 * one-off queries and checks one shipment per request. A dedicated
 * account with a higher limit is requested from Poczta Polska.
 *
 * Every operation of the service is read-only, so connection errors, HTTP
 * 429 and 5xx responses are retried according to the configured policy.
 */
final class TrackingClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly PocztaPolskaConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Test operation: returns "Witaj <name>!", which confirms the credentials.
     */
    public function hello(string $name = 'Poczta Polska'): string
    {
        return Soap::string($this->call('witaj', ['imie' => $name]), 'return') ?? '';
    }

    /**
     * Version of the tracking service.
     */
    public function version(): string
    {
        return Soap::string($this->call('wersja', null), 'return') ?? '';
    }

    /**
     * Maximum number of shipments the account may check in one request.
     */
    public function maxShipments(): int
    {
        return Soap::int($this->call('maksymalnaLiczbaPrzesylek', null), 'return') ?? 1;
    }

    /**
     * Tracks one shipment; check TrackedShipment::found() before reading its details.
     */
    public function track(string $number): TrackedShipment
    {
        $operation = $this->config->trackingInPolish ? 'sprawdzPrzesylkePl' : 'sprawdzPrzesylke';
        $result = $this->call($operation, ['numer' => trim($number)]);

        return TrackedShipment::fromSoap(is_array($result['return'] ?? null) ? $result['return'] : ['numer' => $number, 'status' => '-99']);
    }

    /**
     * Tracks several shipments in one request, optionally limited to events between two dates.
     *
     * The number of shipments per request is limited per account (see
     * maxShipments()); the public account allows one.
     *
     * @param list<string> $numbers
     * @return list<TrackedShipment>
     *
     * @throws TrackingException When the service rejects the request (too many shipments, no permission, invalid dates).
     */
    public function trackMany(array $numbers, ?DateTimeInterface $from = null, ?DateTimeInterface $to = null): array
    {
        $ranged = $from !== null || $to !== null;
        $operation = ($ranged ? 'sprawdzPrzesylkiOdDo' : 'sprawdzPrzesylki') . ($this->config->trackingInPolish ? 'Pl' : '');
        $parameters = ['numer' => array_map(trim(...), $numbers)];

        if ($ranged) {
            $parameters['odDnia'] = ($from ?? CarbonImmutable::now('Europe/Warsaw')->subDays(30))->format('Y-m-d');
            $parameters['doDnia'] = ($to ?? CarbonImmutable::now('Europe/Warsaw'))->format('Y-m-d');
        }

        $result = $this->call($operation, $parameters);
        $message = is_array($result['return'] ?? null) ? $result['return'] : [];
        $status = Soap::int($message, 'status') ?? -99;

        if ($status !== 0) {
            throw TrackingException::status($operation, $status);
        }

        return array_map(TrackedShipment::fromSoap(...), Soap::items($message['przesylki'] ?? null, 'przesylka'));
    }

    /**
     * Calls any tracking operation; a null parameter list sends an empty SOAP body.
     *
     * @param array<string, mixed>|null $parameters
     * @return array<array-key, mixed> The content of the {operation}Response element.
     *
     * @throws TrackingException On a SOAP fault or an unexpected HTTP status.
     * @throws AuthenticationFailed When the WS-Security credentials are rejected.
     * @throws ConnectionFailed When the service cannot be reached.
     */
    public function call(string $operation, ?array $parameters = []): array
    {
        $envelope = Soap::envelope(
            PocztaPolskaConfig::TRACKING_NAMESPACE,
            $parameters === null ? null : $operation,
            $parameters ?? [],
            qualified: true,
            usernameToken: [
                'username' => $this->config->trackingUsername,
                'password' => $this->config->trackingPassword,
                'created' => CarbonImmutable::now(),
            ],
        );

        $request = $this->http->createPendingRequest()
            ->timeout($this->config->timeout)
            ->withHeaders(['SOAPAction' => '"urn:' . $operation . '"'])
            ->withBody($envelope, 'text/xml; charset=utf-8');

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'Poczta Polska tracking'));
        }

        try {
            $response = $this->config->retryPolicy()->apply($request)->post($this->config->trackingEndpoint());
        } catch (ConnectionException $exception) {
            throw ConnectionFailed::during('the tracking service', $operation, $exception);
        }

        $parsed = Soap::parse($response->body());

        if ($response->status() === 401 || ($parsed['fault'] !== null && stripos($parsed['fault']['message'], 'security') !== false)) {
            throw AuthenticationFailed::for('The tracking service', $operation, $response->status());
        }

        if ($parsed['fault'] !== null) {
            throw TrackingException::fault($operation, $parsed['fault']['message'], $response->status());
        }

        if (! $response->successful()) {
            throw TrackingException::fault($operation, sprintf('HTTP status %d', $response->status()), $response->status());
        }

        return $parsed['body'];
    }
}
