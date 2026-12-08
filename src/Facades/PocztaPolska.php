<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Facades;

use Beziworld\PocztaPolska\PocztaPolskaManager;
use Beziworld\PocztaPolska\Testing\PocztaPolskaFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\PocztaPolska\ENadawcaClient connection(?string $name = null)
 * @method static \Beziworld\PocztaPolska\TrackingClient tracking(?string $connection = null)
 * @method static \Beziworld\PocztaPolska\ENadawcaClient using(\Beziworld\PocztaPolska\PocztaPolskaConfig|array<string, mixed> $config)
 * @method static list<string> connectionNames()
 * @method static string getDefaultConnection()
 * @method static void purge(?string $name = null)
 * @method static string hello(string $text = 'hello')
 * @method static bool clearEnvelope(?int $bufferId = null)
 * @method static \Beziworld\PocztaPolska\Data\AddedShipment addShipment(\Beziworld\PocztaPolska\Contracts\Shipment $shipment, ?int $bufferId = null)
 * @method static list<\Beziworld\PocztaPolska\Data\AddedShipment> addShipments(list<\Beziworld\PocztaPolska\Contracts\Shipment> $shipments, ?int $bufferId = null)
 * @method static void removeShipments(list<string> $guids, ?int $bufferId = null)
 * @method static list<\Beziworld\PocztaPolska\Data\Label> prints(list<string> $guids, \Beziworld\PocztaPolska\Enums\PrintKind $kind = \Beziworld\PocztaPolska\Enums\PrintKind::AddressLabel, bool $separateFiles = false, ?\Beziworld\PocztaPolska\Enums\PrintFormat $format = null, ?\Beziworld\PocztaPolska\Enums\PrintResolution $resolution = null)
 * @method static string labels(string|list<string> $guids, ?\Beziworld\PocztaPolska\Enums\PrintFormat $format = null)
 * @method static \Beziworld\PocztaPolska\Data\Envelope sendEnvelope(?int $postingOffice = null, ?int $bufferId = null)
 * @method static \Beziworld\PocztaPolska\Enums\EnvelopeStatus envelopeStatus(int $envelopeId)
 * @method static list<\Beziworld\PocztaPolska\Data\EnvelopeShipment> envelopeContents(int $envelopeId, bool $full = false)
 * @method static string outboxBook(int $envelopeId, bool $includeUnregistered = false)
 * @method static list<\Beziworld\PocztaPolska\Data\Buffer> buffers()
 * @method static \Beziworld\PocztaPolska\Data\Buffer createBuffer(\DateTimeInterface $postingDate, ?int $postingOffice = null, ?string $description = null, bool $active = true)
 * @method static list<\Beziworld\PocztaPolska\Data\PostingOffice> postingOffices()
 * @method static list<\Beziworld\PocztaPolska\Data\Point> points(\Beziworld\PocztaPolska\Enums\Voivodeship|string $voivodeship, bool $pickupPointsOnly = false)
 * @method static list<\Beziworld\PocztaPolska\Data\Point> pointsByPni(int|list<int> $pni)
 * @method static list<\Beziworld\PocztaPolska\Data\ContractCard> cards()
 * @method static void setActiveCard(int $cardId)
 * @method static list<string> guids(int $count = 1)
 * @method static list<\Beziworld\PocztaPolska\Data\InsuranceLevel> insuranceLevels()
 * @method static array<array-key, mixed> call(string $operation, array<string, mixed> $parameters = [])
 * @method static \Beziworld\PocztaPolska\PocztaPolskaConfig config()
 *
 * @see PocztaPolskaManager
 * @see \Beziworld\PocztaPolska\ENadawcaClient
 */
final class PocztaPolska extends Facade
{
    /**
     * Replaces Poczta Polska HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see PocztaPolskaFake::fake().
     */
    public static function fake(array $responses = []): PocztaPolskaFake
    {
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(string): bool)|null $callback Receives the raw SOAP request body.
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?string $guid = null): void
    {
        self::testDouble()->assertLabelRequested($guid);
    }

    public static function assertEnvelopeSent(): void
    {
        self::testDouble()->assertEnvelopeSent();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return PocztaPolskaManager::class;
    }

    /**
     * Test double covering the default endpoints and every endpoint overridden in the configuration.
     */
    private static function testDouble(): PocztaPolskaFake
    {
        $app = static::getFacadeApplication();
        $config = $app?->make('config')->get('poczta-polska', []);
        $endpoints = [];

        foreach ([$config, ...(is_array($config) && is_array($config['connections'] ?? null) ? array_values($config['connections']) : [])] as $options) {
            foreach (['endpoint', 'tracking.endpoint'] as $key) {
                if (is_array($options) && is_string($endpoint = data_get($options, $key)) && $endpoint !== '') {
                    $endpoints[] = $endpoint;
                }
            }
        }

        return new PocztaPolskaFake($app?->make(HttpFactory::class) ?? new HttpFactory(), $endpoints);
    }
}
