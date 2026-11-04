<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Contracts;

/**
 * A shipment that can be added to an e-Nadawca buffer with addShipment.
 *
 * Each implementation maps to one concrete type derived from the abstract
 * przesylkaType of the e-Nadawca schema.
 */
interface Shipment
{
    /**
     * Schema type of the shipment, sent as xsi:type (for example "pocztex2021KurierType").
     */
    public function soapType(): string;

    /**
     * GUID chosen by the caller; the client generates one when null.
     */
    public function guid(): ?string;

    /**
     * The przesylki element content: "@"-prefixed attributes and child elements in schema order.
     *
     * @return array<string, mixed>
     */
    public function toSoap(string $guid): array;
}
