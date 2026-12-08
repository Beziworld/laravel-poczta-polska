<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Testing;

use Beziworld\PocztaPolska\PocztaPolskaConfig;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Poczta Polska clients.
 *
 * It works at the HTTP layer: it answers e-Nadawca and tracking SOAP calls
 * on the integration, production and tracking endpoints (and on endpoints
 * overridden in the configured connections) with canned envelopes chosen by
 * operation, so the real clients, their envelopes and their data objects run
 * unchanged while no request leaves the test. Assertions inspect only the
 * requests sent to those endpoints.
 */
final class PocztaPolskaFake
{
    public const string TRACKING_NUMBER = 'PX6000279796';

    public const string GUID = 'F3A1B2C3D4E5F60718293A4B5C6D7E8F';

    /** @var list<string> */
    private readonly array $endpoints;

    /**
     * @param list<string> $endpoints Additional endpoints, for example overridden in the configured connections.
     */
    public function __construct(private readonly HttpFactory $http, array $endpoints = [])
    {
        $this->endpoints = array_values(array_unique([
            PocztaPolskaConfig::SANDBOX_ENDPOINT,
            PocztaPolskaConfig::PRODUCTION_ENDPOINT,
            PocztaPolskaConfig::TRACKING_ENDPOINT,
            ...$endpoints,
        ]));
    }

    /**
     * Registers the canned responses.
     *
     * @param array<string, mixed> $responses Overrides keyed by operation name such as "addShipment" or "sprawdzPrzesylkePl".
     *        A string is the content of the e-Nadawca {operation}Response element or of the tracking "return" element, or a
     *        whole envelope; a PromiseInterface, Response or Closure(Request) is used as it is.
     */
    public function fake(array $responses = []): self
    {
        $answer = static function (Request $request) use ($responses): mixed {
            $operation = self::operation($request);
            $tracking = self::isTracking($request);
            $response = $responses[$operation] ?? self::defaults()[$operation] ?? null;

            if ($response instanceof Closure) {
                $response = $response($request);
            }

            if ($response === null) {
                return HttpFactory::response(
                    '<?xml version="1.0"?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><soapenv:Fault><faultcode>soapenv:Server</faultcode><faultstring>No fake response for ' . $operation . '</faultstring></soapenv:Fault></soapenv:Body></soapenv:Envelope>',
                    500,
                    ['Content-Type' => 'text/xml; charset=utf-8'],
                );
            }

            if (is_string($response)) {
                $body = match (true) {
                    str_contains($response, ':Envelope') => $response,
                    $tracking => self::trackingEnvelope($operation, $response),
                    default => self::envelope($operation, $response),
                };

                return HttpFactory::response($body, 200, ['Content-Type' => 'text/xml; charset=utf-8']);
            }

            return $response;
        };

        $this->http->fake(array_fill_keys($this->endpoints, $answer));

        return $this;
    }

    /**
     * Asserts that at least one Poczta Polska request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Poczta Polska request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Poczta Polska request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Poczta Polska requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that shipments were added to a buffer, optionally matching the raw SOAP request body.
     *
     * @param (Closure(string): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'addShipment'
            && ($callback === null || $callback($request->body())));
    }

    /**
     * Asserts that labels or other prints were requested, optionally for the given shipment GUID.
     */
    public function assertLabelRequested(?string $guid = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'getPrintForParcel'
            && ($guid === null || str_contains($request->body(), '>' . $guid . '<')));
    }

    /**
     * Asserts that a buffer was handed over to Poczta Polska as an envelope.
     */
    public function assertEnvelopeSent(): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'sendEnvelope');
    }

    /**
     * Requests sent to Poczta Polska, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $endpoints = $this->endpoints;

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(strtok($request->url(), '?'), $endpoints, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Operation of a request, taken from the SOAPAction header of either service.
     */
    public static function operation(Request $request): string
    {
        $action = trim($request->header('SOAPAction')[0] ?? '', '"');

        if (str_starts_with($action, 'urn:')) {
            return substr($action, 4);
        }

        $position = strrpos($action, '/');

        return $position === false ? $action : substr($action, $position + 1);
    }

    private static function isTracking(Request $request): bool
    {
        return str_starts_with(trim($request->header('SOAPAction')[0] ?? '', '"'), 'urn:');
    }

    private static function envelope(string $operation, string $content): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="'
            . PocztaPolskaConfig::NAMESPACE . '"><SOAP-ENV:Body><ns1:' . $operation . 'Response>' . $content . '</ns1:' . $operation . 'Response></SOAP-ENV:Body></SOAP-ENV:Envelope>';
    }

    private static function trackingEnvelope(string $operation, string $content): string
    {
        return '<?xml version=\'1.0\' encoding=\'utf-8\'?><soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"><soapenv:Body><ns:'
            . $operation . 'Response xmlns:ns="' . PocztaPolskaConfig::TRACKING_NAMESPACE . '"><ns:return xmlns:ax21="http://ws.sledzenie.pocztapolska.pl/xsd" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . $content . '</ns:return></ns:' . $operation . 'Response></soapenv:Body></soapenv:Envelope>';
    }

    /**
     * @return array<string, string|Closure(Request): string>
     */
    private static function defaults(): array
    {
        $number = self::TRACKING_NUMBER;
        $event = static fn(string $code, string $name, string $time, bool $final): string => '<ax21:zdarzenie><ax21:czas>' . $time . '</ax21:czas>'
            . '<ax21:jednostka><ax21:daneSzczegolowe><ax21:miejscowosc>Warszawa</ax21:miejscowosc><ax21:pna>00-940</ax21:pna></ax21:daneSzczegolowe><ax21:nazwa>UP Warszawa 1</ax21:nazwa></ax21:jednostka>'
            . '<ax21:kod>' . $code . '</ax21:kod><ax21:konczace>' . ($final ? 'true' : 'false') . '</ax21:konczace><ax21:nazwa>' . $name . '</ax21:nazwa><ax21:przyczyna xsi:nil="true"/></ax21:zdarzenie>';
        $shipment = '<ax21:danePrzesylki><ax21:dataNadania>2026-11-02</ax21:dataNadania><ax21:format>M</ax21:format><ax21:kodKrajuNadania>PL</ax21:kodKrajuNadania><ax21:kodKrajuPrzezn>PL</ax21:kodKrajuPrzezn>'
            . '<ax21:kodRodzPrzes>PX</ax21:kodRodzPrzes><ax21:masa>1.0</ax21:masa><ax21:numer>' . $number . '</ax21:numer><ax21:rodzPrzes>Pocztex Kurier</ax21:rodzPrzes>'
            . '<ax21:urzadNadania><ax21:nazwa>UP Kraków 1</ax21:nazwa></ax21:urzadNadania><ax21:zakonczonoObsluge>true</ax21:zakonczonoObsluge><ax21:zdarzenia>'
            . $event('P_NAD', 'Nadanie', '2026-11-02 14:31', false) . $event('P_D', 'Doręczenie', '2026-11-03 10:05', true)
            . '</ax21:zdarzenia></ax21:danePrzesylki><ax21:numer>' . $number . '</ax21:numer><ax21:status>0</ax21:status>';

        return [
            'hello' => '<out>pong</out>',
            // Every submitted shipment is accepted under its own GUID; the first one gets the fake tracking number.
            'addShipment' => static function (Request $request) use ($number): string {
                preg_match_all('/guid="([^"]+)"/', $request->body(), $matches);
                $retvals = '';

                foreach (array_values(array_unique($matches[1])) as $index => $guid) {
                    $retvals .= '<retval numerNadania="' . ($index === 0 ? $number : $number . $index) . '" guid="' . $guid . '"/>';
                }

                return $retvals !== '' ? $retvals : '<retval numerNadania="' . $number . '" guid="' . self::GUID . '"/>';
            },
            'clearEnvelope' => '<retval>true</retval>',
            'clearEnvelopeByGuids' => '',
            'getPrintForParcel' => '<printResult><guid>' . self::GUID . '</guid><print>' . base64_encode("%PDF-1.4\n% fake Poczta Polska label\n") . '</print></printResult>',
            'sendEnvelope' => '<idEnvelope>987654</idEnvelope><envelopeStatus>WYSLANY</envelopeStatus><envelopeFilename>EN_987654.xml</envelopeFilename>',
            'getEnvelopeStatus' => '<envelopeStatus>PRZYJETY</envelopeStatus>',
            'getUrzedyNadania' => '<urzedyNadania urzadNadania="260578" opis="UP Warszawa 1" nazwaWydruk="Warszawa 1"/>',
            'getGuid' => '<guid>' . self::GUID . '</guid>',
            'witaj' => 'Witaj Poczta Polska!',
            'sprawdzPrzesylke' => $shipment,
            'sprawdzPrzesylkePl' => $shipment,
        ];
    }
}
