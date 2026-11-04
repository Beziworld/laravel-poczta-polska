<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Enums\DeliveryHour;
use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Enums\ShipmentChannel;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\PocztexSerializer;
use DateTimeInterface;

/**
 * Pocztex 2.0 Kurier shipment (pocztex2021KurierType), the main courier product.
 *
 * Weight in grams (required for Pocztex 2.0), declared value and cash on
 * delivery in PLN. Set pickupPoint to the PNI of a post office, a partner
 * point or an Automat Pocztex locker to deliver it there ("Odbiór w
 * Punkcie"); the recipient e-mail or mobile number is then required.
 * Without postingPoint or channel the shipment is collected by a courier.
 */
final readonly class PocztexCourier implements Shipment
{
    /**
     * @param list<PocztexParcel> $additionalParcels Further parcels to the same recipient (multi-parcel shipment).
     */
    public function __construct(
        public Address $receiver,
        public int $weight,
        public ?PocztexFormat $format = null,
        public ?CashOnDelivery $cashOnDelivery = null,
        public ?Insurance $insurance = null,
        public ?float $declaredValue = null,
        public bool $fragile = false,
        public bool $oversized = false,
        public ?string $contents = null,
        public ?string $reference = null,
        public ?string $description = null,
        public ?Address $sender = null,
        public ?Address $returnAddress = null,
        public bool $contentCheck = false,
        public bool $personalDelivery = false,
        public bool $saturdayCollection = false,
        public int|string|null $pickupPoint = null,
        public int|string|null $postingPoint = null,
        public ?ShipmentChannel $channel = null,
        public ?DeliveryHour $deliveryHour = null,
        public ?DateTimeInterface $deliveryDate = null,
        public bool $envelope = false,
        public array $additionalParcels = [],
        public ?DateTimeInterface $labelExpiresAt = null,
        public ?DateTimeInterface $plannedPostingDate = null,
        public ?string $trackingNumber = null,
        public ?string $guid = null,
    ) {
        if ($guid !== null) {
            Guid::assertValid($guid);
        }
    }

    public function soapType(): string
    {
        return 'pocztex2021KurierType';
    }

    public function guid(): ?string
    {
        return $this->guid;
    }

    public function toSoap(string $guid): array
    {
        return PocztexSerializer::common($this, $guid) + array_filter([
            'subPrzesylka' => PocztexSerializer::parcels($this->additionalParcels),
            'punktOdbioru' => $this->pickupPoint !== null ? ['@id' => (string) $this->pickupPoint] : null,
            'punktNadania' => $this->postingPoint !== null ? ['@id' => (string) $this->postingPoint] : null,
            'kopertaPocztex' => $this->envelope ? true : null,
            'godzinaDoreczenia' => $this->deliveryHour?->value,
            'doreczenieWeWskazanymDniu' => $this->deliveryDate?->format('Y-m-d'),
            'shipmentChannel' => $this->channel?->value,
            'labelExpirationDate' => $this->labelExpiresAt?->format('Y-m-d'),
        ], static fn(mixed $value): bool => $value !== null && $value !== []);
    }
}
