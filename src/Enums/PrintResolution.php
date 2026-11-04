<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Printer resolution of ZPL documents (PrintResolutionEnum).
 */
enum PrintResolution: string
{
    case Dpi203 = 'DPI_203';
    case Dpi300 = 'DPI_300';
}
