<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * A posting office covered by the sender's contract (urzadNadaniaFullType).
 *
 * The id is the value expected by sendEnvelope as urzadNadania.
 */
final readonly class PostingOffice
{
    public function __construct(
        public int $id,
        public ?string $description = null,
        public ?string $printName = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        return new self(
            id: Soap::int($node, '@urzadNadania') ?? 0,
            description: Soap::string($node, '@opis'),
            printName: Soap::string($node, '@nazwaWydruk'),
        );
    }
}
