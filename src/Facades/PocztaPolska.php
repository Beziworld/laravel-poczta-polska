<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Facades;

use Beziworld\PocztaPolska\PocztaPolskaManager;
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
    protected static function getFacadeAccessor(): string
    {
        return PocztaPolskaManager::class;
    }
}
