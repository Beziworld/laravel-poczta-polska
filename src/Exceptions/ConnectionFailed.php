<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

use Throwable;

/**
 * Raised when a Poczta Polska service cannot be reached (DNS, TLS, timeout).
 *
 * Write operations are never retried automatically: after a timeout of
 * addShipment or sendEnvelope check the buffer or envelope state before
 * sending the data again.
 */
final class ConnectionFailed extends PocztaPolskaException
{
    public function __construct(string $message, private readonly string $operation, ?Throwable $previous = null)
    {
        parent::__construct($message, null, $previous);
    }

    public static function during(string $service, string $operation, Throwable $previous): self
    {
        return new self(sprintf('Could not connect to %s (%s): %s', $service, $operation, $previous->getMessage()), $operation, $previous);
    }

    public function operation(): string
    {
        return $this->operation;
    }
}
