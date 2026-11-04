<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Enums\TodayArea;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\PocztexSerializer;
use DateTimeInterface;

/**
 * Pocztex 2.0 Na Dziś shipment (pocztex2021NaDzisType), delivered on the day of posting.
 *
 * Weight in grams, amounts in PLN, distance in kilometres.
 */
final readonly class PocztexToday implements Shipment
{
    /**
     * @param list<PocztexParcel> $additionalParcels Further parcels to the same recipient (multi-parcel shipment).
     */
    public function __construct(
        public Address $receiver,
        public int $weight,
        public ?PocztexFormat $format = null,
        public ?TodayArea $area = null,
        public ?int $distance = null,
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
        public array $additionalParcels = [],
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
        return 'pocztex2021NaDzisType';
    }

    public function guid(): ?string
    {
        return $this->guid;
    }

    public function toSoap(string $guid): array
    {
        return PocztexSerializer::common($this, $guid) + array_filter([
            'subPrzesylka' => PocztexSerializer::parcels($this->additionalParcels),
            'odleglosc' => $this->distance,
            'obszar' => $this->area?->value,
        ], static fn(mixed $value): bool => $value !== null && $value !== []);
    }
}
