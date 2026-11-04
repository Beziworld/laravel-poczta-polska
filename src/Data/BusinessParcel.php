<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Enums\BusinessSize;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\Money;
use DateTimeInterface;

/**
 * Pocztex Kurier 48 shipment (przesylkaBiznesowaType).
 *
 * Weight in grams, declared value and cash on delivery in PLN. Set
 * pickupOffice to the PNI of a post office to deliver it there for
 * collection (urzadWydaniaEPrzesylki).
 */
final readonly class BusinessParcel implements Shipment
{
    public function __construct(
        public Address $receiver,
        public int $weight,
        public BusinessSize $size = BusinessSize::S,
        public ?CashOnDelivery $cashOnDelivery = null,
        public ?Insurance $insurance = null,
        public ?float $declaredValue = null,
        public bool $fragile = false,
        public bool $nonStandard = false,
        public bool $contentCheck = false,
        public int|string|null $pickupOffice = null,
        public ?string $reference = null,
        public ?string $description = null,
        public ?Address $sender = null,
        public ?Address $returnAddress = null,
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
        return 'przesylkaBiznesowaType';
    }

    public function guid(): ?string
    {
        return $this->guid;
    }

    public function toSoap(string $guid): array
    {
        return array_filter([
            '@guid' => $guid,
            '@opis' => $this->description,
            '@planowanaDataNadania' => $this->plannedPostingDate?->format('Y-m-d'),
            '@numerNadania' => $this->trackingNumber,
            '@masa' => $this->weight,
            '@gabaryt' => $this->size->value,
            '@niestandardowa' => $this->nonStandard ? true : null,
            '@wartosc' => $this->declaredValue !== null ? Money::grosze($this->declaredValue) : null,
            '@ostroznie' => $this->fragile ? true : null,
            '@numerPrzesylkiKlienta' => $this->reference,
            'adres' => $this->receiver->toSoap(),
            'nadawca' => $this->sender?->toSoap(),
            'pobranie' => $this->cashOnDelivery?->toSoap(),
            'urzadWydaniaEPrzesylki' => $this->pickupOffice !== null ? ['@id' => (string) $this->pickupOffice] : null,
            'ubezpieczenie' => $this->insurance?->toSoap(),
            'adresDlaZwrotu' => $this->returnAddress?->toSoap(),
            'sprawdzenieZawartosciPrzesylkiPrzezOdbiorce' => $this->contentCheck ? true : null,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
