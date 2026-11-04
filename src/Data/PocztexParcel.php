<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Support\Money;

/**
 * An additional parcel of a multi-parcel Pocztex 2.0 shipment (subPocztex2021KurierType / subPocztex2021NaDzisType).
 *
 * Weight in grams; declared value in PLN.
 */
final readonly class PocztexParcel
{
    public function __construct(
        public int $weight,
        public ?PocztexFormat $format = null,
        public ?float $declaredValue = null,
        public ?CashOnDelivery $cashOnDelivery = null,
        public ?Insurance $insurance = null,
        public bool $fragile = false,
        public bool $oversized = false,
        public ?string $reference = null,
        public ?string $trackingNumber = null,
        public ?string $guid = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toSoap(string $guid): array
    {
        return array_filter([
            '@guid' => $this->guid ?? $guid,
            'pobranie' => $this->cashOnDelivery?->toSoap(),
            'ubezpieczenie' => $this->insurance?->toSoap(),
            'numerNadania' => $this->trackingNumber,
            'masa' => $this->weight,
            'wartosc' => $this->declaredValue !== null ? Money::grosze($this->declaredValue) : null,
            'ostroznie' => $this->fragile ? true : null,
            'ponadgabaryt' => $this->oversized ? true : null,
            'format' => $this->format?->value,
            'numerPrzesylkiKlienta' => $this->reference,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
