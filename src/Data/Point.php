<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Support\Soap;

/**
 * A post office, partner pickup point or Automat Pocztex locker (placowkaPocztowaType).
 *
 * The id is the PNI used as punktOdbioru or punktNadania. Opening hours
 * are keyed by the day names of the API (poniedzialek ... niedziela,
 * robocze, swieta) and hold "HH:MM:SS" ranges. The maximum COD amount is
 * expressed in PLN.
 */
final readonly class Point
{
    /**
     * @param array<string, list<array{from: ?string, to: ?string}>> $openingHours
     * @param list<string> $paymentMethods BLIK, CARD, ONLINE
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $type = null,
        public ?string $network = null,
        public ?string $street = null,
        public ?string $houseNumber = null,
        public ?string $apartmentNumber = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $municipality = null,
        public ?string $district = null,
        public ?string $voivodeship = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?string $description = null,
        public ?string $function = null,
        public bool $pickupPoint = false,
        public bool $smsNotification = false,
        public ?float $maxCashOnDelivery = null,
        public array $paymentMethods = [],
        public array $openingHours = [],
        public ?string $externalId = null,
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        $location = is_array($node['lokalizacjaGeograficzna'] ?? null) ? $node['lokalizacjaGeograficzna'] : [];
        $longitude = is_array($location['dlugosc'] ?? null) ? Soap::float($location['dlugosc'], '@dec') : null;
        $latitude = is_array($location['szerokosc'] ?? null) ? Soap::float($location['szerokosc'], '@dec') : null;
        $name = Soap::string($node, '@nazwa') ?? '';

        return new self(
            id: Soap::int($node, '@id') ?? 0,
            name: $name,
            type: Soap::string($node, 'typ'),
            network: Soap::string($node, '@siecPlacowek'),
            street: Soap::string($node, '@ulica'),
            houseNumber: Soap::string($node, '@numerDomu'),
            apartmentNumber: Soap::string($node, '@numerLokalu'),
            postalCode: self::postalCode(Soap::string($node, '@kodPocztowy')),
            city: Soap::string($node, '@miejscowosc'),
            municipality: Soap::string($node, '@miejsce'),
            district: Soap::string($node, '@powiat'),
            voivodeship: Soap::string($node, '@wojewodztwo'),
            latitude: $latitude,
            longitude: $longitude,
            description: Soap::string($node, 'opis'),
            function: Soap::string($node, 'funkcja'),
            pickupPoint: Soap::bool($node, '@punktWydaniaPrzesylkiBiznesowej') ?? false,
            smsNotification: Soap::bool($node, '@powiadomienieSMS') ?? false,
            maxCashOnDelivery: Soap::float($node, 'maksymalnaKwotaPobrania'),
            paymentMethods: Soap::strings($node['rodzajPlatnosci'] ?? []),
            openingHours: self::openingHours($node['godzinyPracy'] ?? null),
            externalId: Soap::string($node, '@idZPO'),
        );
    }

    /**
     * Whether the point is an Automat Pocztex parcel locker.
     */
    public function isLocker(): bool
    {
        return $this->type === 'AUTOMAT' || $this->network === 'AUTOMAT POCZTEX';
    }

    /**
     * Formats "00904" as "00-904"; other values are returned unchanged.
     */
    private static function postalCode(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{5}$/', $value) === 1 ? substr($value, 0, 2) . '-' . substr($value, 2) : $value;
    }

    /**
     * @return array<string, list<array{from: ?string, to: ?string}>>
     */
    private static function openingHours(mixed $node): array
    {
        if (! is_array($node)) {
            return [];
        }

        $hours = [];

        foreach ($node as $day => $ranges) {
            foreach (Soap::items($ranges) as $range) {
                $hours[(string) $day][] = ['from' => Soap::string($range, 'od'), 'to' => Soap::string($range, 'do')];
            }
        }

        return $hours;
    }
}
