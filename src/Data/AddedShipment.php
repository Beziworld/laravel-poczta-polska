<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * Result of addShipment for one shipment (addShipmentResponseItemType).
 */
final readonly class AddedShipment
{
    /**
     * @param list<ApiError> $errors
     */
    public function __construct(
        public string $guid,
        public ?string $trackingNumber = null,
        public array $errors = [],
        public ?string $pickupTransactionNumber = null,
        public ?string $waybillNumber = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        return new self(
            guid: Soap::string($node, '@guid') ?? '',
            trackingNumber: Soap::string($node, '@numerNadania'),
            errors: ApiError::listFrom($node['error'] ?? null),
            pickupTransactionNumber: Soap::string($node, '@numerTransakcjiOdbioru'),
            waybillNumber: Soap::string($node, '@numerListuPrzewozowego'),
        );
    }

    /**
     * Whether e-Nadawca accepted the shipment (no error with a number of 1 or above).
     */
    public function isSuccessful(): bool
    {
        return ApiError::failures($this->errors) === [];
    }
}
