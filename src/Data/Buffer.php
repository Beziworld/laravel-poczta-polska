<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;

/**
 * A buffer (bufor) collecting shipments before they are sent as an envelope (buforType).
 *
 * The planned posting date is printed on the labels; the posting office is
 * where the shipments will be handed over.
 */
final readonly class Buffer
{
    public function __construct(
        public int $id,
        public ?CarbonImmutable $postingDate = null,
        public ?int $postingOffice = null,
        public bool $active = false,
        public ?string $description = null,
        public ?int $cardId = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        $date = Soap::string($node, '@dataNadania');

        return new self(
            id: Soap::int($node, '@idBufor') ?? 0,
            postingDate: $date !== null ? CarbonImmutable::parse($date, 'Europe/Warsaw')->startOfDay() : null,
            postingOffice: Soap::int($node, '@urzadNadania'),
            active: Soap::bool($node, '@active') ?? false,
            description: Soap::string($node, '@opis'),
            cardId: Soap::int($node, 'idKarta'),
        );
    }
}
