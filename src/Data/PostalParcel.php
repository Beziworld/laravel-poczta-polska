<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Enums\Category;
use Beziworld\PocztaPolska\Enums\PostalSize;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\Money;
use DateTimeInterface;

/**
 * Paczka Pocztowa, the domestic postal parcel (paczkaPocztowaType).
 *
 * Weight in grams, declared value in PLN.
 */
final readonly class PostalParcel implements Shipment
{
    public function __construct(
        public Address $receiver,
        public Category $category = Category::Economy,
        public PostalSize $size = PostalSize::A,
        public ?int $weight = null,
        public ?float $declaredValue = null,
        public ?Insurance $insurance = null,
        public ?int $receiptConfirmations = null,
        public bool $posteRestante = false,
        public ?string $reference = null,
        public ?string $description = null,
        public ?Address $sender = null,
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
        return 'paczkaPocztowaType';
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
            '@posteRestante' => $this->posteRestante ? true : null,
            '@iloscPotwierdzenOdbioru' => $this->receiptConfirmations,
            '@kategoria' => $this->category->value,
            '@gabaryt' => $this->size->value,
            '@masa' => $this->weight,
            '@wartosc' => $this->declaredValue !== null ? Money::grosze($this->declaredValue) : null,
            '@numerPrzesylkiKlienta' => $this->reference,
            'adres' => $this->receiver->toSoap(),
            'nadawca' => $this->sender?->toSoap(),
            'ubezpieczenie' => $this->insurance?->toSoap(),
        ], static fn(mixed $value): bool => $value !== null);
    }
}
