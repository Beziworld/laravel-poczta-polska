<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Enums\EnvelopeStatus;
use Beziworld\PocztaPolska\Support\Soap;

/**
 * An envelope (zbiór) of shipments handed over to Poczta Polska with sendEnvelope.
 */
final readonly class Envelope
{
    /**
     * @param list<ApiError> $errors Informational messages or per-shipment errors reported with the envelope.
     */
    public function __construct(
        public int $id,
        public ?EnvelopeStatus $status = null,
        public array $errors = [],
        public ?string $filename = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        $status = Soap::string($node, 'envelopeStatus') ?? Soap::string($node, '@envelopeStatus');

        return new self(
            id: Soap::int($node, 'idEnvelope') ?? Soap::int($node, '@idEnvelope') ?? 0,
            status: $status !== null ? EnvelopeStatus::tryFrom($status) : null,
            errors: ApiError::listFrom($node['error'] ?? null),
            filename: Soap::strings($node['envelopeFilename'] ?? null)[0] ?? null,
        );
    }
}
