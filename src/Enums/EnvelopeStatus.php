<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Processing status of an envelope sent with sendEnvelope (envelopeStatusType).
 */
enum EnvelopeStatus: string
{
    case Sent = 'WYSLANY';
    case Delivered = 'DOSTARCZONY';
    case Accepted = 'PRZYJETY';
    case Validated = 'WALIDOWANY';
    case Invalid = 'BLEDNY';

    public function isFailed(): bool
    {
        return $this === self::Invalid;
    }
}
