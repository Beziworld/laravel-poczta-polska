<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Contracts\Shipment;
use Beziworld\PocztaPolska\Enums\Category;
use Beziworld\PocztaPolska\Enums\PostalSize;
use Beziworld\PocztaPolska\Support\Guid;
use DateTimeInterface;

/**
 * Domestic registered letter, "przesyłka polecona" (przesylkaPoleconaKrajowaType).
 *
 * Weight in grams. Format is S, M or L. e-Nadawca does not assign a
 * tracking number to this product when none is given.
 */
final readonly class RegisteredLetter implements Shipment
{
    public function __construct(
        public Address $receiver,
        public Category $category = Category::Economy,
        public ?string $format = null,
        public ?PostalSize $size = null,
        public ?int $weight = null,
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
        return 'przesylkaPoleconaKrajowaType';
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
            '@gabaryt' => $this->size?->value,
            '@format' => $this->format,
            '@masa' => $this->weight,
            '@numerPrzesylkiKlienta' => $this->reference,
            'adres' => $this->receiver->toSoap(),
            'nadawca' => $this->sender?->toSoap(),
        ], static fn(mixed $value): bool => $value !== null);
    }
}
