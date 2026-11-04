<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

/**
 * Recipient, sender or return address (adresType).
 *
 * The name fields hold at most 60 characters each; name2 carries the rest
 * of a long name or the surname. The country is omitted for domestic
 * shipments when null.
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $street,
        public string $houseNumber,
        public string $city,
        public string $postalCode,
        public ?string $apartmentNumber = null,
        public ?string $name2 = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $mobile = null,
        public ?string $contactPerson = null,
        public ?string $country = null,
        public ?string $taxId = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toSoap(): array
    {
        return array_filter([
            '@nazwa' => $this->name,
            '@nazwa2' => $this->name2,
            '@ulica' => $this->street,
            '@numerDomu' => $this->houseNumber,
            '@numerLokalu' => $this->apartmentNumber,
            '@miejscowosc' => $this->city,
            '@kodPocztowy' => $this->postalCode,
            '@kraj' => $this->country,
            '@telefon' => $this->phone,
            '@email' => $this->email,
            '@mobile' => $this->mobile,
            '@osobaKontaktowa' => $this->contactPerson,
            '@nip' => $this->taxId,
        ], static fn(?string $value): bool => $value !== null && $value !== '');
    }
}
