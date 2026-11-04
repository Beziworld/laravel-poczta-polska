<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Delivery area of a Pocztex 2.0 Na Dziś shipment (obszarType).
 */
enum TodayArea: string
{
    case City = 'MIASTO';
    case Country = 'KRAJ';
}
