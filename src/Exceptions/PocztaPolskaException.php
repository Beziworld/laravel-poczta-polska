<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for every error raised by the Poczta Polska integration.
 *
 * errorNumber() returns the numeric error reported by the service when
 * there is one: the e-Nadawca errorNumber (for example 40102 when a product
 * is not on the contract) or the status of the tracking service (for
 * example -1 when too many shipments were requested at once).
 */
class PocztaPolskaException extends RuntimeException
{
    public function __construct(string $message = '', private readonly ?int $errorNumber = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $errorNumber ?? 0, $previous);
    }

    public function errorNumber(): ?int
    {
        return $this->errorNumber;
    }
}
