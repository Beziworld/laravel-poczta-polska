<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Result of a tracking query for one shipment (status of the Przesylka element).
 */
enum TrackingStatus: int
{
    case Found = 0;
    case FoundWithDuplicates = 1;
    case NoEventsInPeriod = 2;
    case NotFound = -1;
    case InvalidNumber = -2;
    case OtherError = -99;

    public static function fromCode(?int $code): self
    {
        return $code === null ? self::OtherError : (self::tryFrom($code) ?? self::OtherError);
    }

    /**
     * Whether the response carries shipment details.
     */
    public function hasData(): bool
    {
        return $this === self::Found || $this === self::FoundWithDuplicates;
    }
}
