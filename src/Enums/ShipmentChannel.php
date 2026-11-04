<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Where a Pocztex 2.0 Kurier shipment is handed over (shipmentChannelPocztex2021Enum).
 *
 * When both a channel and a posting point are given, the channel decides.
 */
enum ShipmentChannel: string
{
    case PostOffice = 'PP';
    case ParcelLocker = 'APM';
    case Courier = 'COURIER';
}
