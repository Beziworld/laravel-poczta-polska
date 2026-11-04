<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Support;

use Beziworld\PocztaPolska\Data\PocztexCourier;
use Beziworld\PocztaPolska\Data\PocztexParcel;
use Beziworld\PocztaPolska\Data\PocztexToday;

/**
 * Serializes the elements shared by the Pocztex 2.0 shipment types.
 *
 * Elements follow the schema sequence: przesylkaType, then
 * przesylkaRejestrowanaType, then pocztex2021Type. Elements specific to
 * Kurier or Na Dziś are appended by the shipment classes.
 */
final class PocztexSerializer
{
    /**
     * @return array<string, mixed>
     */
    public static function common(PocztexCourier|PocztexToday $shipment, string $guid): array
    {
        return array_filter([
            '@guid' => $guid,
            '@opis' => $shipment->description,
            '@planowanaDataNadania' => $shipment->plannedPostingDate?->format('Y-m-d'),
            '@numerNadania' => $shipment->trackingNumber,
            'adres' => $shipment->receiver->toSoap(),
            'nadawca' => $shipment->sender?->toSoap(),
            'pobranie' => $shipment->cashOnDelivery?->toSoap(),
            'ubezpieczenie' => $shipment->insurance?->toSoap(),
            'masa' => $shipment->weight,
            'wartosc' => $shipment->declaredValue !== null ? Money::grosze($shipment->declaredValue) : null,
            'ostroznie' => $shipment->fragile,
            'ponadgabaryt' => $shipment->oversized ? true : null,
            'format' => $shipment->format?->value,
            'numerPrzesylkiKlienta' => $shipment->reference,
            'adresDlaZwrotu' => $shipment->returnAddress?->toSoap(),
            'odbiorWSobote' => $shipment->saturdayCollection ? true : null,
            'zawartosc' => $shipment->contents !== null ? ['zawartoscInna' => $shipment->contents] : null,
            'sprawdzenieZawartosciPrzesylkiPrzezOdbiorce' => $shipment->contentCheck ? true : null,
            'doreczenieDoRakWlasnych' => $shipment->personalDelivery ? true : null,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * Additional parcels, each with its own GUID.
     *
     * @param list<PocztexParcel> $parcels
     * @return list<array<string, mixed>>
     */
    public static function parcels(array $parcels): array
    {
        return array_map(static fn(PocztexParcel $parcel): array => $parcel->toSoap(Guid::generate()), $parcels);
    }
}
