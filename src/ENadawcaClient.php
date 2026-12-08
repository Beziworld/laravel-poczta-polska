<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Data\AddedShipment;
use Beziworld\PocztaPolska\Data\ApiError;
use Beziworld\PocztaPolska\Data\Buffer;
use Beziworld\PocztaPolska\Data\ContractCard;
use Beziworld\PocztaPolska\Data\Envelope;
use Beziworld\PocztaPolska\Data\EnvelopeShipment;
use Beziworld\PocztaPolska\Data\InsuranceLevel;
use Beziworld\PocztaPolska\Data\Label;
use Beziworld\PocztaPolska\Data\Point;
use Beziworld\PocztaPolska\Data\PostingOffice;
use Beziworld\PocztaPolska\Enums\EnvelopeStatus;
use Beziworld\PocztaPolska\Enums\PrintFormat;
use Beziworld\PocztaPolska\Enums\PrintKind;
use Beziworld\PocztaPolska\Enums\PrintResolution;
use Beziworld\PocztaPolska\Enums\Voivodeship;
use Beziworld\PocztaPolska\Exceptions\ApiException;
use Beziworld\PocztaPolska\Exceptions\AuthenticationFailed;
use Beziworld\PocztaPolska\Exceptions\ConnectionFailed;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\HttpLogger;
use Beziworld\PocztaPolska\Support\Soap;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Client of the e-Nadawca (Elektroniczny Nadawca) WebAPI.
 *
 * Shipments are collected in a buffer with addShipment, labels are printed
 * with getPrintForParcel and the buffer is handed over to Poczta Polska as
 * an envelope with sendEnvelope, on the same day as the first shipment was
 * added. Requests are SOAP 1.1 with HTTP Basic authentication. Only the
 * read-only operations listed in RETRYABLE_OPERATIONS are retried after
 * transient failures; operations that change data (addShipment,
 * sendEnvelope, clearEnvelope, ...) have no idempotency key and are sent
 * exactly once.
 */
final class ENadawcaClient
{
    public const int SHIPMENT_LIMIT = 500;

    /**
     * Read-only operations that are safe to repeat after a connection error, HTTP 429 or a 5xx response.
     */
    public const array RETRYABLE_OPERATIONS = [
        'hello',
        'getPrintForParcel',
        'getEnvelopeStatus',
        'getEnvelopeContentFull',
        'getEnvelopeContentShort',
        'getOutboxBook',
        'getEnvelopeBuforList',
        'getUrzedyNadania',
        'getPlacowkiPocztowe',
        'getPlacowkaPocztowa',
        'getKarty',
        'getGuid',
        'getUbezpieczeniaInfo',
    ];

    private ?TrackingClient $tracking = null;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly PocztaPolskaConfig $config,
        private readonly ?string $connectionName = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): PocztaPolskaConfig
    {
        return $this->config;
    }

    public function connectionName(): ?string
    {
        return $this->connectionName;
    }

    /**
     * Tracking client using the tracking credentials of the same account.
     */
    public function tracking(): TrackingClient
    {
        return $this->tracking ??= new TrackingClient($this->http, $this->config, $this->logger);
    }

    /**
     * Test operation: returns the given text, which confirms the credentials and the environment.
     */
    public function hello(string $text = 'hello'): string
    {
        return Soap::string($this->call('hello', ['in' => $text]), 'out') ?? '';
    }

    /**
     * Removes the active buffer (or the given one) with every shipment that was not sent yet.
     *
     * Recommended before the first addShipment of a working session.
     */
    public function clearEnvelope(?int $bufferId = null): bool
    {
        $result = $this->call('clearEnvelope', ['idBufor' => $bufferId]);
        $this->ensureNoErrors('clearEnvelope', $result);

        return Soap::bool($result, 'retval') ?? true;
    }

    /**
     * Adds one shipment to the buffer and returns it with its tracking number.
     *
     * @throws ApiException When e-Nadawca rejects the shipment; apiErrors() lists every reason.
     */
    public function addShipment(Shipment $shipment, ?int $bufferId = null): AddedShipment
    {
        $added = $this->addShipments([$shipment], $bufferId)[0] ?? throw ApiException::fault('addShipment', 'the response contains no shipment', null);

        if (! $added->isSuccessful()) {
            throw ApiException::errors('addShipment', ApiError::failures($added->errors));
        }

        return $added;
    }

    /**
     * Adds up to 500 shipments to the buffer; rejected shipments carry their own errors and are not thrown.
     *
     * Shipments without a GUID receive a generated one, returned in AddedShipment::$guid.
     *
     * @param list<Shipment> $shipments
     * @return list<AddedShipment> In the order of the given shipments.
     */
    public function addShipments(array $shipments, ?int $bufferId = null): array
    {
        if ($shipments === [] || count($shipments) > self::SHIPMENT_LIMIT) {
            throw new \InvalidArgumentException(sprintf('addShipment accepts from 1 to %d shipments per call.', self::SHIPMENT_LIMIT));
        }

        $guids = [];
        $items = [];

        foreach ($shipments as $shipment) {
            $guid = $shipment->guid() ?? Guid::generate();
            $guids[] = $guid;
            $items[] = ['@xsi:type' => $shipment->soapType()] + $shipment->toSoap($guid);
        }

        $result = $this->call('addShipment', ['przesylki' => $items, 'idBufor' => $bufferId]);
        $added = [];

        foreach (Soap::items($result, 'retval') as $item) {
            $shipment = AddedShipment::fromSoap($item);
            $added[$shipment->guid] = $shipment;
        }

        if ($added === []) {
            $this->ensureNoErrors('addShipment', $result);

            throw ApiException::fault('addShipment', 'the response contains no shipment', null);
        }

        $ordered = [];

        foreach ($guids as $guid) {
            $ordered[] = $added[$guid] ?? new AddedShipment($guid, errors: [new ApiError(1, 'The shipment is missing from the response.', $guid)]);
        }

        return $ordered;
    }

    /**
     * Removes shipments from the buffer by their GUIDs (multi-parcel shipments by the GUID of the main parcel).
     *
     * @param list<string> $guids
     */
    public function removeShipments(array $guids, ?int $bufferId = null): void
    {
        $this->ensureNoErrors('clearEnvelopeByGuids', $this->call('clearEnvelopeByGuids', ['guid' => $guids, 'idBufor' => $bufferId]));
    }

    /**
     * Documents of added shipments: address labels by default, one file per shipment or one file for all.
     *
     * @param list<string> $guids 1 to 500 shipment GUIDs.
     * @return list<Label>
     *
     * @throws ApiException When e-Nadawca reports an error for any shipment.
     */
    public function prints(
        array $guids,
        PrintKind $kind = PrintKind::AddressLabel,
        bool $separateFiles = false,
        ?PrintFormat $format = null,
        ?PrintResolution $resolution = null,
    ): array {
        $result = $this->call('getPrintForParcel', [
            'guid' => $guids,
            'type' => [
                'kind' => $kind->value,
                'method' => $separateFiles ? 'EACH_PARCEL_SEPARATELY' : 'ALL_PARCELS_IN_ONE_FILE',
                'format' => ($format ?? $this->config->labelFormat)->value,
                'resolution' => ($resolution ?? $this->config->labelResolution)?->value,
            ],
        ]);

        $this->ensureNoErrors('getPrintForParcel', $result);
        $labels = [];

        foreach (Soap::items($result, 'printResult') as $item) {
            $content = self::binary($item['print'] ?? null);

            if ($content !== null) {
                $labels[] = new Label($content, Soap::string($item, 'guid'));
            }
        }

        return $labels;
    }

    /**
     * Address labels of the given shipments as one document (PDF or ZPL, as configured).
     *
     * @param string|list<string> $guids
     */
    public function labels(string|array $guids, ?PrintFormat $format = null): string
    {
        $labels = $this->prints(is_string($guids) ? [$guids] : $guids, PrintKind::AddressLabel, false, $format);

        return ($labels[0] ?? throw ApiException::fault('getPrintForParcel', 'no label was returned', null))->content;
    }

    /**
     * Sends the buffer to Poczta Polska as an envelope; the buffer is destroyed afterwards.
     *
     * Must be called on the same day as the first addShipment since the last
     * sendEnvelope or clearEnvelope. The posting office defaults to the
     * configured one; see postingOffices().
     *
     * @throws ApiException When the envelope was not created.
     */
    public function sendEnvelope(?int $postingOffice = null, ?int $bufferId = null): Envelope
    {
        $result = $this->call('sendEnvelope', [
            'urzadNadania' => $postingOffice ?? $this->config->postingOffice,
            'idBufor' => $bufferId,
        ]);

        $envelope = Envelope::fromSoap($result);

        if ($envelope->id === 0) {
            $failures = ApiError::failures($envelope->errors);

            throw $failures !== [] ? ApiException::errors('sendEnvelope', $failures) : ApiException::fault('sendEnvelope', 'no envelope was created', null);
        }

        return $envelope;
    }

    /**
     * Processing status of a sent envelope.
     */
    public function envelopeStatus(int $envelopeId): EnvelopeStatus
    {
        $result = $this->call('getEnvelopeStatus', ['idEnvelope' => $envelopeId]);
        $this->ensureNoErrors('getEnvelopeStatus', $result);
        $status = Soap::string($result, 'envelopeStatus');

        return ($status !== null ? EnvelopeStatus::tryFrom($status) : null) ?? throw ApiException::fault('getEnvelopeStatus', sprintf('unknown envelope status "%s"', $status ?? ''), null);
    }

    /**
     * Shipments of a sent envelope with their tracking numbers, charges and confirmation status.
     *
     * @param bool $full Whether to include the full shipment data (getEnvelopeContentFull) in EnvelopeShipment::$details.
     * @return list<EnvelopeShipment>
     */
    public function envelopeContents(int $envelopeId, bool $full = false): array
    {
        $operation = $full ? 'getEnvelopeContentFull' : 'getEnvelopeContentShort';
        $shipments = [];

        foreach (Soap::items($this->call($operation, ['idEnvelope' => $envelopeId]), 'przesylka') as $item) {
            if ($full) {
                $short = is_array($item['przesylkaShort'] ?? null) ? $item['przesylkaShort'] : [];
                $details = is_array($item['przesylkaFull'] ?? null) ? $item['przesylkaFull'] : [];
                $shipments[] = EnvelopeShipment::fromSoap($short, $details);

                continue;
            }

            $shipments[] = EnvelopeShipment::fromSoap($item);
        }

        return $shipments;
    }

    /**
     * Posting book ("Książka nadawcza") of a sent envelope, as PDF.
     */
    public function outboxBook(int $envelopeId, bool $includeUnregistered = false): string
    {
        $result = $this->call('getOutboxBook', ['idEnvelope' => $envelopeId, 'includeNierejestrowane' => $includeUnregistered ? true : null]);
        $this->ensureNoErrors('getOutboxBook', $result);

        return self::binary($result['pdfContent'] ?? null) ?? throw ApiException::fault('getOutboxBook', 'no document was returned', null);
    }

    /**
     * Buffers defined through the API.
     *
     * @return list<Buffer>
     */
    public function buffers(): array
    {
        $result = $this->call('getEnvelopeBuforList');
        $this->ensureNoErrors('getEnvelopeBuforList', $result);

        return array_map(Buffer::fromSoap(...), Soap::items($result, 'bufor'));
    }

    /**
     * Creates a buffer with a planned posting date (printed on labels) and a posting office.
     */
    public function createBuffer(DateTimeInterface $postingDate, ?int $postingOffice = null, ?string $description = null, bool $active = true): Buffer
    {
        $result = $this->call('createEnvelopeBufor', ['bufor' => [[
            '@dataNadania' => $postingDate->format('Y-m-d'),
            '@urzadNadania' => $postingOffice ?? $this->config->postingOffice,
            '@active' => $active,
            '@opis' => $description,
        ]]]);

        $this->ensureNoErrors('createEnvelopeBufor', $result);
        $created = Soap::items($result, 'createdBufor')[0] ?? throw ApiException::fault('createEnvelopeBufor', 'no buffer was created', null);

        return Buffer::fromSoap($created);
    }

    /**
     * Posting offices covered by the contract; sendEnvelope accepts only these.
     *
     * @return list<PostingOffice>
     */
    public function postingOffices(): array
    {
        return array_map(PostingOffice::fromSoap(...), Soap::items($this->call('getUrzedyNadania'), 'urzedyNadania'));
    }

    /**
     * Post offices, partner points and Automat Pocztex lockers of a voivodeship.
     *
     * Poczta Polska recommends refreshing the list once a day. With
     * $pickupPointsOnly only places offering "Odbiór w Punkcie"
     * (punktWydaniaPrzesylkiBiznesowej) are returned.
     *
     * @return list<Point>
     */
    public function points(Voivodeship|string $voivodeship, bool $pickupPointsOnly = false): array
    {
        $code = $voivodeship instanceof Voivodeship ? $voivodeship->value : str_pad($voivodeship, 2, '0', STR_PAD_LEFT);
        $points = array_map(Point::fromSoap(...), Soap::items($this->call('getPlacowkiPocztowe', ['idWojewodztwo' => $code]), 'placowka'));

        return $pickupPointsOnly ? array_values(array_filter($points, static fn(Point $point): bool => $point->pickupPoint)) : $points;
    }

    /**
     * Points by their PNI numbers.
     *
     * @param int|list<int> $pni
     * @return list<Point>
     */
    public function pointsByPni(int|array $pni): array
    {
        return array_map(Point::fromSoap(...), Soap::items($this->call('getPlacowkaPocztowa', ['pni' => is_int($pni) ? [$pni] : $pni]), 'placowka'));
    }

    /**
     * Contract cards available to the account.
     *
     * @return list<ContractCard>
     */
    public function cards(): array
    {
        $result = $this->call('getKarty');
        $this->ensureNoErrors('getKarty', $result);

        return array_map(ContractCard::fromSoap(...), Soap::items($result, 'karta'));
    }

    /**
     * Selects the contract card on which further shipments are registered.
     */
    public function setActiveCard(int $cardId): void
    {
        $this->ensureNoErrors('setAktywnaKarta', $this->call('setAktywnaKarta', ['idKarta' => $cardId]));
    }

    /**
     * Shipment GUIDs generated by e-Nadawca (1 to 100).
     *
     * @return list<string>
     */
    public function guids(int $count = 1): array
    {
        return Soap::strings($this->call('getGuid', ['ilosc' => max(1, min(100, $count))])['guid'] ?? []);
    }

    /**
     * Insurance amounts available per shipment type.
     *
     * @return list<InsuranceLevel>
     */
    public function insuranceLevels(): array
    {
        return array_map(InsuranceLevel::fromSoap(...), Soap::items($this->call('getUbezpieczeniaInfo'), 'poziomyUbezpieczenia'));
    }

    /**
     * Calls any e-Nadawca operation. Child elements are unqualified; use "@"-prefixed keys for attributes.
     *
     * @param array<string, mixed> $parameters
     * @return array<array-key, mixed> The content of the {operation}Response element.
     *
     * @throws ApiException On a SOAP fault or an unexpected HTTP status.
     * @throws AuthenticationFailed When the credentials are rejected.
     * @throws ConnectionFailed When the service cannot be reached.
     */
    public function call(string $operation, array $parameters = []): array
    {
        [$username, $password] = $this->config->credentials();
        $envelope = Soap::envelope(PocztaPolskaConfig::NAMESPACE, $operation, $parameters);

        $request = $this->http->createPendingRequest()
            ->timeout($this->config->timeout)
            ->withBasicAuth($username, $password)
            ->withHeaders(['SOAPAction' => PocztaPolskaConfig::NAMESPACE . '/' . $operation])
            ->withBody($envelope, 'text/xml; charset=utf-8');

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'Poczta Polska e-Nadawca'));
        }

        if (in_array($operation, self::RETRYABLE_OPERATIONS, true)) {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            $response = $request->post($this->config->endpoint());
        } catch (ConnectionException $exception) {
            throw ConnectionFailed::during('e-Nadawca', $operation, $exception);
        }

        if ($response->status() === 401) {
            throw AuthenticationFailed::for('e-Nadawca', $operation, 401);
        }

        $parsed = Soap::parse($response->body());

        if ($parsed['fault'] !== null) {
            throw ApiException::fault($operation, $parsed['fault']['message'], $response->status());
        }

        if (! $response->successful()) {
            throw ApiException::fault($operation, sprintf('HTTP status %d', $response->status()), $response->status());
        }

        return $parsed['body'];
    }

    /**
     * @param array<array-key, mixed> $result
     */
    private function ensureNoErrors(string $operation, array $result): void
    {
        $failures = ApiError::failures(ApiError::listFrom($result['error'] ?? null));

        if ($failures !== []) {
            throw ApiException::errors($operation, $failures);
        }
    }

    private static function binary(mixed $value): ?string
    {
        $decoded = is_string($value) && $value !== '' ? base64_decode(trim($value), true) : false;

        return $decoded !== false && $decoded !== '' ? $decoded : null;
    }
}
