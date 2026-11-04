<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

/**
 * Shipment insurance (ubezpieczenieType).
 *
 * The amount must be one of the levels returned by insuranceLevels()
 * (getUbezpieczeniaInfo); the type is currently always STANDARD.
 */
final readonly class Insurance
{
    public function __construct(
        public float $amount,
        public string $type = 'STANDARD',
        public ?bool $acceptTerms = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toSoap(): array
    {
        return array_filter([
            '@rodzaj' => $this->type,
            '@kwota' => $this->amount,
            '@akceptacjaOWU' => $this->acceptTerms,
        ], static fn(mixed $value): bool => $value !== null);
    }
}
