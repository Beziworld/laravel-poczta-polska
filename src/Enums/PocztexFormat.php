<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Size format of a Pocztex 2.0 shipment (formatPocztex2021Type).
 */
enum PocztexFormat: string
{
    case S = 'S';
    case M = 'M';
    case L = 'L';
    case XL = 'XL';
    case XXL = '2XL';
}
