<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * A contract card (karta umowy) of the e-Nadawca account (kartaType).
 *
 * Shipments are registered on the active card; switch it with setActiveCard().
 */
final readonly class ContractCard
{
    public function __construct(
        public int $id,
        public ?string $description = null,
        public bool $active = false,
        public ?int $type = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        return new self(
            id: Soap::int($node, '@idKarta') ?? 0,
            description: Soap::string($node, '@opis'),
            active: Soap::bool($node, '@aktywna') ?? false,
            type: Soap::int($node, '@typ'),
        );
    }
}
