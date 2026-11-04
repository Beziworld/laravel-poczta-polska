<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Category of a letter or a postal parcel (kategoriaType).
 */
enum Category: string
{
    case Economy = 'EKONOMICZNA';
    case Priority = 'PRIORYTETOWA';
}
