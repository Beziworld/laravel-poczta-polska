<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

/**
 * Raised when a Poczta Polska service rejects the credentials.
 *
 * e-Nadawca answers HTTP 401 (integration and production accounts are
 * separate); the tracking service answers a WS-Security fault.
 */
final class AuthenticationFailed extends PocztaPolskaException
{
    public function __construct(string $message, private readonly string $operation, private readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }

    public static function for(string $service, string $operation, ?int $httpStatus): self
    {
        return new self(sprintf('%s rejected the credentials (%s). Check the username, the password and the environment.', $service, $operation), $operation, $httpStatus);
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
