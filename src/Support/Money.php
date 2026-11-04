<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Support;

/**
 * Amount conversions for e-Nadawca, which expects COD amounts and declared values in grosze.
 */
final class Money
{
    /**
     * Converts an amount in PLN to grosze, rounding to avoid floating point errors (123.45 becomes 12345).
     */
    public static function grosze(float|int $amount): int
    {
        return (int) round($amount * 100);
    }

    /**
     * Converts grosze returned by the API to PLN.
     */
    public static function pln(?int $grosze): ?float
    {
        return $grosze !== null ? round($grosze / 100, 2) : null;
    }
}
