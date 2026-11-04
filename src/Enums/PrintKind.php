<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Kind of document printed by getPrintForParcel (PrintKindEnum).
 */
enum PrintKind: string
{
    case AddressLabel = 'ADDRESS_LABEL';
    case AddressLabelByGuid = 'ADDRESS_LABEL_BY_GUID';
    case CustomsDeclaration = 'CUSTOMS_DECLARATION';
    case ReturnDocumentsLabel = 'ADDRESS_LABEL_FOR_RETURN_DOCUMENTS';
    case Checklist = 'CHECKLIST';
    case CashOnDeliveryForm = 'COLLECT_ON_DELIVERY_FORM';
    case Waybill = 'WAYBILL';
    case Report = 'REPORT';
    case EReturnLabel = 'ADDRESS_LABEL_FOR_ERETURN';
    case ForeignReturnLabel = 'ADDRESS_LABEL_FOR_FOREGIN_RETURN';
}
