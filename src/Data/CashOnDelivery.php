<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Enums\CodMethod;
use Beziworld\PocztaPolska\Support\Money;

/**
 * Cash on delivery (pobranieType).
 *
 * The amount is given in PLN and sent in grosze. A bank account number
 * selects a bank transfer payout; without it the amount is paid out by
 * postal order unless a method is given explicitly.
 */
final readonly class CashOnDelivery
{
    public function __construct(
        public float $amount,
        public ?string $bankAccount = null,
        public ?string $title = null,
        public ?CodMethod $method = null,
    ) {}

    public function amountInGrosze(): int
    {
        return Money::grosze($this->amount);
    }

    public function resolvedMethod(): CodMethod
    {
        return $this->method ?? ($this->bankAccount !== null ? CodMethod::BankTransfer : CodMethod::PostalOrder);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSoap(): array
    {
        return array_filter([
            '@sposobPobrania' => $this->resolvedMethod()->value,
            '@kwotaPobrania' => $this->amountInGrosze(),
            '@nrb' => $this->bankAccount !== null ? preg_replace('/\D+/', '', $this->bankAccount) : null,
            '@tytulem' => $this->title,
        ], static fn(mixed $value): bool => $value !== null && $value !== '');
    }
}
