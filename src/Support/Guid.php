<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Support;

/**
 * Shipment identifiers for e-Nadawca (guidType: a string of exactly 32 characters).
 */
final class Guid
{
    /**
     * A random 32-character upper-case hexadecimal identifier.
     */
    public static function generate(): string
    {
        return strtoupper(bin2hex(random_bytes(16)));
    }

    /**
     * Validates a GUID supplied by the caller.
     *
     * @throws \InvalidArgumentException When the value is not 32 characters long.
     */
    public static function assertValid(string $guid): string
    {
        if (strlen($guid) !== 32) {
            throw new \InvalidArgumentException(sprintf('An e-Nadawca GUID must have exactly 32 characters, "%s" given.', $guid));
        }

        return $guid;
    }
}
