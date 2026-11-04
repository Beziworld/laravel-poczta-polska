<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Enums;

/**
 * Shipment state derived from a tracking event code.
 *
 * Poczta Polska publishes the mapping of event codes to states in
 * "Lista zdarzeń dla przesyłki / Events list for the shipment". Event
 * names may change, so integrations should rely on the codes.
 */
enum TrackingState: string
{
    case NotificationLeft = 'AW';
    case Delivered = 'DO';
    case InDelivery = 'DOR';
    case Posted = 'NA';
    case CustomsClearance = 'OCP';
    case ReadyForPickup = 'ODB';
    case PickedUp = 'OP';
    case Prepared = 'PRZ';
    case InTransit = 'TR';
    case DepartedFromPoland = 'WYPL';
    case Returned = 'ZW';

    /**
     * Event code to state code, as published by Poczta Polska.
     *
     * @var array<string, string>
     */
    public const array EVENTS = [
        'P_A' => 'AW',
        'P_ADR' => 'AW',
        'P_ADRK' => 'TR',
        'P_APP' => 'AW',
        'P_D' => 'DO',
        'P_DDP' => 'DOR',
        'P_DKAO' => 'ODB',
        'P_DKAOD' => 'DOR',
        'P_DS' => 'DO',
        'P_KOD' => 'DOR',
        'P_KWD' => 'ODB',
        'P_NAD' => 'NA',
        'P_ND' => 'DOR',
        'P_NDB' => 'DOR',
        'P_NDD' => 'DOR',
        'P_NDZ' => 'ZW',
        'P_OWP' => 'OP',
        'P_OWU' => 'OP',
        'P_PA' => 'AW',
        'P_PKN' => 'DOR',
        'P_PKP' => 'DOR',
        'P_PPDN' => 'DOR',
        'P_PWP' => 'ODB',
        'P_PZL' => 'TR',
        'P_REJ_KN1' => 'PRZ',
        'P_ROZL_CEL' => 'OCP',
        'P_S' => 'DO',
        'P_WD' => 'DOR',
        'P_WEOC' => 'TR',
        'P_WEPL' => 'TR',
        'P_WPUCPP' => 'OCP',
        'P_WPUCWKP' => 'OCP',
        'P_WYOC' => 'TR',
        'P_WYPL' => 'WYPL',
        'P_WZL' => 'TR',
        'P_ZDUN' => 'ZW',
        'P_ZPD' => 'DOR',
        'P_ZPNA' => 'DO',
        'P_ZPNP' => 'DOR',
        'P_ZPUCPP' => 'OCP',
        'P_ZPUCWKP' => 'OCP',
        'P_ZWC' => 'OCP',
        'P_ZWOLDDOR' => 'OCP',
        'P_ZZPZ' => 'ZW',
        'P_ZZP' => 'OCP',
    ];

    /**
     * State of a tracking event code; null for codes outside the published list.
     */
    public static function forEvent(?string $code): ?self
    {
        $state = $code !== null ? (self::EVENTS[strtoupper(trim($code))] ?? null) : null;

        return $state !== null ? self::from($state) : null;
    }

    /**
     * Whether the shipment reached the recipient (delivered or collected at a point).
     */
    public function isDelivered(): bool
    {
        return $this === self::Delivered || $this === self::PickedUp;
    }

    /**
     * Whether the shipment waits for the recipient at a post office, a point or a locker.
     */
    public function isAwaitingPickup(): bool
    {
        return $this === self::ReadyForPickup || $this === self::NotificationLeft;
    }
}
