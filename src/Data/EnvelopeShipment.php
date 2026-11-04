<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Money;
use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;

/**
 * A shipment of a sent envelope (przesylkaShortType, optionally with the full przesylkaType data).
 *
 * Status is NOWA, NIEPOTWIERDZONA, POTWIERDZONA (confirmed at the posting
 * office) or BRAK. Charge and COD amounts are converted to PLN.
 */
final readonly class EnvelopeShipment
{
    /**
     * @param array<array-key, mixed> $details Full shipment data from getEnvelopeContentFull; empty for the short version.
     */
    public function __construct(
        public string $guid,
        public ?string $trackingNumber = null,
        public ?CarbonImmutable $postedOn = null,
        public ?float $charge = null,
        public ?float $cashOnDelivery = null,
        public ?string $status = null,
        public array $details = [],
    ) {}

    /**
     * @param array<array-key, mixed> $short
     * @param array<array-key, mixed> $details
     */
    public static function fromSoap(array $short, array $details = []): self
    {
        $date = Soap::string($short, '@dataNadania');

        return new self(
            guid: Soap::string($short, '@guid') ?? '',
            trackingNumber: Soap::string($short, '@numerNadania'),
            postedOn: $date !== null ? CarbonImmutable::parse($date, 'Europe/Warsaw')->startOfDay() : null,
            charge: Money::pln(Soap::int($short, '@razem')),
            cashOnDelivery: Money::pln(Soap::int($short, '@pobranie')),
            status: Soap::string($short, '@status'),
            details: $details,
        );
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'POTWIERDZONA';
    }
}
