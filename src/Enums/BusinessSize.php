<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Size of a Pocztex Kurier 48 shipment (gabarytBiznesowaType).
 *
 * Maximum dimensions in cm: XS 25x20x10, S 30x25x15, M 35x30x20,
 * L 45x35x25, XL 60x50x30.
 */
enum BusinessSize: string
{
    case XS = 'XS';
    case S = 'S';
    case M = 'M';
    case L = 'L';
    case XL = 'XL';
    case XXL = 'XXL';
}
