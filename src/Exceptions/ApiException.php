<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Exceptions;

use Beziworld\PocztaPolska\Data\ApiError;

/**
 * Raised when e-Nadawca reports an error or answers with a SOAP fault.
 *
 * errors() holds every errorType element of the response (errorNumber,
 * errorDesc and the guid of the affected shipment); errorNumber() returns
 * the first of them. The official list of error numbers is distributed with
 * the WebAPI documentation as "EN_lista_bledow(error_list).txt".
 */
final class ApiException extends PocztaPolskaException
{
    /**
     * @param list<ApiError> $errors
     */
    public function __construct(
        string $message,
        private readonly string $operation,
        private readonly array $errors = [],
        private readonly ?int $httpStatus = null,
        ?int $errorNumber = null,
    ) {
        parent::__construct($message, $errorNumber ?? ($errors[0] ?? null)?->number);
    }

    /**
     * @param list<ApiError> $errors
     */
    public static function errors(string $operation, array $errors): self
    {
        $summary = implode('; ', array_map(static fn(ApiError $error): string => $error->number . ': ' . $error->description, $errors));

        return new self(sprintf('Poczta Polska %s failed: %s', $operation, $summary !== '' ? $summary : 'unknown error'), $operation, $errors);
    }

    public static function fault(string $operation, string $message, ?int $httpStatus): self
    {
        return new self(sprintf('Poczta Polska %s failed: %s', $operation, $message), $operation, [], $httpStatus);
    }

    public function operation(): string
    {
        return $this->operation;
    }

    /**
     * @return list<ApiError>
     */
    public function apiErrors(): array
    {
        return $this->errors;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }
}
