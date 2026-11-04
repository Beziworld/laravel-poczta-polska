<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Enums\TrackingState;
use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;

/**
 * One event of a tracked shipment (Zdarzenie).
 *
 * Integrations should rely on the code (for example P_NAD posted, P_D
 * delivered), because names may change. The time is interpreted in the
 * Europe/Warsaw time zone; the raw value is kept in time.
 */
final readonly class TrackingEvent
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $time = null,
        public ?CarbonImmutable $occurredAt = null,
        public ?string $unit = null,
        public ?string $unitPostalCode = null,
        public ?string $unitCity = null,
        public bool $final = false,
        public ?string $reasonCode = null,
        public ?string $reasonName = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        $unit = is_array($node['jednostka'] ?? null) ? $node['jednostka'] : [];
        $details = is_array($unit['daneSzczegolowe'] ?? null) ? $unit['daneSzczegolowe'] : [];
        $reason = is_array($node['przyczyna'] ?? null) ? $node['przyczyna'] : [];
        $time = Soap::string($node, 'czas');

        return new self(
            code: Soap::string($node, 'kod') ?? '',
            name: Soap::string($node, 'nazwa') ?? '',
            time: $time,
            occurredAt: self::parseTime($time),
            unit: Soap::string($unit, 'nazwa'),
            unitPostalCode: Soap::string($details, 'pna'),
            unitCity: Soap::string($details, 'miejscowosc'),
            final: Soap::bool($node, 'konczace') ?? false,
            reasonCode: Soap::string($reason, 'kod'),
            reasonName: Soap::string($reason, 'nazwa'),
        );
    }

    /**
     * State of the shipment after this event, from the published event code list.
     */
    public function state(): ?TrackingState
    {
        return TrackingState::forEvent($this->code);
    }

    public function isDelivered(): bool
    {
        return $this->state()?->isDelivered() ?? false;
    }

    public function isAwaitingPickup(): bool
    {
        return $this->state()?->isAwaitingPickup() ?? false;
    }

    private static function parseTime(?string $time): ?CarbonImmutable
    {
        if ($time === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($time, 'Europe/Warsaw');
        } catch (\Throwable) {
            return null;
        }
    }
}
