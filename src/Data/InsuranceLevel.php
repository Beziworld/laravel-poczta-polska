<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * An insurance amount available for a shipment type (ubezpieczeniaInfoType).
 */
final readonly class InsuranceLevel
{
    public function __construct(
        public string $shipmentType,
        public float $amount,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        return new self(
            shipmentType: Soap::string($node, '@typPrzesylki') ?? '',
            amount: Soap::float($node, '@kwota') ?? 0.0,
        );
    }
}
