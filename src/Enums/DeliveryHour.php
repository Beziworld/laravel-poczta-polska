<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Guaranteed delivery hour of a Pocztex 2.0 Kurier shipment (godzinaDoreczeniaPocztex2021Enum).
 */
enum DeliveryHour: string
{
    case By8 = 'DO_GODZ_8';
    case By9 = 'DO_GODZ_9';
    case By12 = 'DO_GODZ_12';
    case After17 = 'PO_GODZ_17';
}
