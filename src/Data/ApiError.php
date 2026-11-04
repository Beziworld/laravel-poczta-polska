<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * One errorType element of an e-Nadawca response.
 *
 * Number 0 is informational only; numbers of 1 and above mean the
 * operation failed for the object identified by guid.
 */
final readonly class ApiError
{
    public function __construct(
        public int $number,
        public string $description,
        public ?string $guid = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        return new self(
            number: Soap::int($node, '@errorNumber') ?? 0,
            description: Soap::string($node, '@errorDesc') ?? '',
            guid: Soap::string($node, '@guid'),
        );
    }

    /**
     * @return list<self>
     */
    public static function listFrom(mixed $node): array
    {
        return array_map(self::fromSoap(...), Soap::items($node));
    }

    public function isError(): bool
    {
        return $this->number >= 1;
    }

    /**
     * Errors of the list that mean a failure (informational messages removed).
     *
     * @param list<self> $errors
     * @return list<self>
     */
    public static function failures(array $errors): array
    {
        return array_values(array_filter($errors, static fn(self $error): bool => $error->isError()));
    }
}
