<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Events;

use Beziworld\PocztaPolska\Data\TrackingEvent;

/**
 * Dispatched by "poczta-polska:track" when the latest tracking event of a shipment has a new code.
 *
 * The first sighting of a shipment is dispatched as well, with a null previous status.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
    ) {}

    public function status(): string
    {
        return $this->event->code;
    }

    public function isDelivered(): bool
    {
        return $this->event->isDelivered();
    }
}
