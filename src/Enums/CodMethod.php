<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * How collected cash on delivery is paid out to the sender (sposobPobraniaType).
 */
enum CodMethod: string
{
    case BankTransfer = 'RACHUNEK_BANKOWY';
    case PostalOrder = 'PRZEKAZ';
}
