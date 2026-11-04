<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * File format of printed documents (PrintFormatEnum).
 */
enum PrintFormat: string
{
    case Pdf = 'PDF_FORMAT';
    case Zpl = 'ZPL_FORMAT';
}
