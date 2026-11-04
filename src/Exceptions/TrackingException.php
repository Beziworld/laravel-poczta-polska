<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

/**
 * Raised when the tracking service rejects a batch request or answers with a SOAP fault.
 *
 * errorNumber() holds the status of the response: -1 (too many shipments
 * in one request), -2 (the account may not check several shipments), -3
 * (invalid dates) or -99 (other error).
 */
final class TrackingException extends PocztaPolskaException
{
    public function __construct(string $message, private readonly string $operation, ?int $errorNumber = null, private readonly ?int $httpStatus = null)
    {
        parent::__construct($message, $errorNumber);
    }

    public static function status(string $operation, int $status): self
    {
        $reason = match ($status) {
            -1 => 'too many shipments in one request',
            -2 => 'the account may not check several shipments at once',
            -3 => 'invalid dates',
            default => 'other error',
        };

        return new self(sprintf('Poczta Polska tracking %s failed (%d): %s', $operation, $status, $reason), $operation, $status);
    }

    public static function fault(string $operation, string $message, ?int $httpStatus): self
    {
        return new self(sprintf('Poczta Polska tracking %s failed: %s', $operation, $message), $operation, null, $httpStatus);
    }

    public function operation(): string
    {
        return $this->operation;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }
}
