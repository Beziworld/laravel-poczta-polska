<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Size of a postal parcel or a registered letter (gabarytType).
 */
enum PostalSize: string
{
    case A = 'GABARYT_A';
    case B = 'GABARYT_B';
}
