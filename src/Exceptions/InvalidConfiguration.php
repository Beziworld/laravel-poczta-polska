<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

/**
 * Raised when the package configuration is incomplete or refers to an unknown connection.
 */
final class InvalidConfiguration extends PocztaPolskaException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('Poczta Polska "%s" is not configured. Set %s in the environment.', $key, $env));
    }

    public static function unknownConnection(string $name): self
    {
        return new self(sprintf('Poczta Polska connection "%s" is not defined in config/poczta-polska.php.', $name));
    }
}
