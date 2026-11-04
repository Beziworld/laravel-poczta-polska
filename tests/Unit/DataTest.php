<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Data\Address;
use Beziworld\PocztaPolska\Data\BusinessParcel;
use Beziworld\PocztaPolska\Data\CashOnDelivery;
use Beziworld\PocztaPolska\Data\Insurance;
use Beziworld\PocztaPolska\Data\PocztexCourier;
use Beziworld\PocztaPolska\Data\PocztexParcel;
use Beziworld\PocztaPolska\Data\PocztexToday;
use Beziworld\PocztaPolska\Data\Point;
use Beziworld\PocztaPolska\Data\PostalParcel;
use Beziworld\PocztaPolska\Data\RegisteredLetter;
use Beziworld\PocztaPolska\Enums\BusinessSize;
use Beziworld\PocztaPolska\Enums\Category;
use Beziworld\PocztaPolska\Enums\CodMethod;
use Beziworld\PocztaPolska\Enums\DeliveryHour;
use Beziworld\PocztaPolska\Enums\EnvelopeStatus;
use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Enums\PostalSize;
use Beziworld\PocztaPolska\Enums\ShipmentChannel;
use Beziworld\PocztaPolska\Enums\TodayArea;
use Beziworld\PocztaPolska\Enums\TrackingState;
use Beziworld\PocztaPolska\Enums\TrackingStatus;
use Beziworld\PocztaPolska\Support\Guid;
use Beziworld\PocztaPolska\Support\Money;
use Carbon\CarbonImmutable;

const GUID = '26DAD48809B7F19F225F5D1F111B55BB';

function receiver(): Address
{
    return new Address('Adam Kowalski', 'Młyńska', '12B', 'Warszawa', '00-006', apartmentNumber: '7', phone: '322913035', email: 'adam@example.com', mobile: '784123048');
}

it('maps an address to adresType attributes and skips empty values', function (): void {
    expect(receiver()->toSoap())->toBe([
        '@nazwa' => 'Adam Kowalski',
        '@ulica' => 'Młyńska',
        '@numerDomu' => '12B',
        '@numerLokalu' => '7',
        '@miejscowosc' => 'Warszawa',
        '@kodPocztowy' => '00-006',
        '@telefon' => '322913035',
        '@email' => 'adam@example.com',
        '@mobile' => '784123048',
    ]);
});

it('converts cash on delivery to grosze and picks the payout method', function (): void {
    $transfer = new CashOnDelivery(123.45, '25 1010 0000 0000 0000 0000 0000', 'Order 1');

    expect($transfer->amountInGrosze())->toBe(12345)
        ->and($transfer->toSoap())->toBe(['@sposobPobrania' => 'RACHUNEK_BANKOWY', '@kwotaPobrania' => 12345, '@nrb' => '25101000000000000000000000', '@tytulem' => 'Order 1'])
        ->and((new CashOnDelivery(19.99))->resolvedMethod())->toBe(CodMethod::PostalOrder)
        ->and((new CashOnDelivery(0.1 + 0.2))->amountInGrosze())->toBe(30)
        ->and(Money::grosze(123.45))->toBe(12345)
        ->and(Money::pln(1999))->toBe(19.99)
        ->and(Money::pln(null))->toBeNull();
});

it('serialises insurance with the STANDARD type', function (): void {
    expect((new Insurance(5000))->toSoap())->toBe(['@rodzaj' => 'STANDARD', '@kwota' => 5000.0])
        ->and((new Insurance(1000, acceptTerms: true))->toSoap())->toBe(['@rodzaj' => 'STANDARD', '@kwota' => 1000.0, '@akceptacjaOWU' => true]);
});

it('serialises a Pocztex Kurier shipment in schema order with a pickup point', function (): void {
    $shipment = new PocztexCourier(
        receiver: receiver(),
        weight: 1000,
        format: PocztexFormat::M,
        cashOnDelivery: new CashOnDelivery(320, '25101000000000000000000000', 'COD'),
        insurance: new Insurance(1000),
        declaredValue: 250.5,
        contents: 'klocki',
        reference: 'ORDER-1',
        description: 'abc123',
        contentCheck: true,
        pickupPoint: 536966,
        deliveryHour: DeliveryHour::By12,
        deliveryDate: CarbonImmutable::parse('2026-11-06'),
        channel: ShipmentChannel::Courier,
        additionalParcels: [new PocztexParcel(500, PocztexFormat::S, guid: str_repeat('A', 32))],
        guid: GUID,
    );

    $soap = $shipment->toSoap(GUID);

    expect($shipment->soapType())->toBe('pocztex2021KurierType')
        ->and($shipment->guid())->toBe(GUID)
        ->and(array_keys($soap))->toBe([
            '@guid', '@opis', 'adres', 'pobranie', 'ubezpieczenie', 'masa', 'wartosc', 'ostroznie', 'format', 'numerPrzesylkiKlienta', 'zawartosc',
            'sprawdzenieZawartosciPrzesylkiPrzezOdbiorce', 'subPrzesylka', 'punktOdbioru', 'godzinaDoreczenia', 'doreczenieWeWskazanymDniu', 'shipmentChannel',
        ])
        ->and($soap['wartosc'])->toBe(25050)
        ->and($soap['ostroznie'])->toBeFalse()
        ->and($soap['punktOdbioru'])->toBe(['@id' => '536966'])
        ->and($soap['zawartosc'])->toBe(['zawartoscInna' => 'klocki'])
        ->and($soap['subPrzesylka'])->toBe([['@guid' => str_repeat('A', 32), 'masa' => 500, 'format' => 'S']])
        ->and($soap['doreczenieWeWskazanymDniu'])->toBe('2026-11-06');
});

it('serialises a Pocztex Na Dziś shipment with its area and distance', function (): void {
    $soap = (new PocztexToday(receiver(), 2000, PocztexFormat::L, TodayArea::City, 12, fragile: true))->toSoap(GUID);

    expect(array_keys($soap))->toBe(['@guid', 'adres', 'masa', 'ostroznie', 'format', 'odleglosc', 'obszar'])
        ->and($soap['obszar'])->toBe('MIASTO')
        ->and($soap['ostroznie'])->toBeTrue()
        ->and((new PocztexToday(receiver(), 1))->soapType())->toBe('pocztex2021NaDzisType');
});

it('serialises a postal parcel, a registered letter and a Pocztex Kurier 48 shipment with attributes', function (): void {
    $parcel = (new PostalParcel(receiver(), Category::Priority, PostalSize::B, 1230, declaredValue: 10, insurance: new Insurance(1000)))->toSoap(GUID);
    $letter = (new RegisteredLetter(receiver(), format: 'S', weight: 50, receiptConfirmations: 1))->toSoap(GUID);
    $business = (new BusinessParcel(receiver(), 1230, BusinessSize::XS, new CashOnDelivery(123.45, '12345678901234567890123456', 'FV 123'), declaredValue: 523.45, fragile: true, pickupOffice: 123456))->toSoap(GUID);

    expect($parcel)->toMatchArray(['@kategoria' => 'PRIORYTETOWA', '@gabaryt' => 'GABARYT_B', '@masa' => 1230, '@wartosc' => 1000, 'ubezpieczenie' => ['@rodzaj' => 'STANDARD', '@kwota' => 1000.0]])
        ->and($letter)->toMatchArray(['@kategoria' => 'EKONOMICZNA', '@format' => 'S', '@masa' => 50, '@iloscPotwierdzenOdbioru' => 1])
        ->and($letter)->not->toHaveKey('@gabaryt')
        ->and($business)->toMatchArray(['@gabaryt' => 'XS', '@masa' => 1230, '@wartosc' => 52345, '@ostroznie' => true, 'urzadWydaniaEPrzesylki' => ['@id' => '123456']])
        ->and($business['pobranie']['@kwotaPobrania'] ?? null)->toBe(12345)
        ->and(array_keys($business))->toBe(['@guid', '@masa', '@gabaryt', '@wartosc', '@ostroznie', 'adres', 'pobranie', 'urzadWydaniaEPrzesylki']);
});

it('generates and validates 32-character GUIDs', function (): void {
    expect(Guid::generate())->toMatch('/^[0-9A-F]{32}$/')
        ->and(Guid::generate())->not->toBe(Guid::generate())
        ->and(Guid::assertValid(GUID))->toBe(GUID);

    new PostalParcel(receiver(), guid: 'too-short');
})->throws(InvalidArgumentException::class, 'exactly 32 characters');

it('maps tracking event codes to the published states', function (): void {
    expect(TrackingState::forEvent('P_D'))->toBe(TrackingState::Delivered)
        ->and(TrackingState::forEvent('p_owp'))->toBe(TrackingState::PickedUp)
        ->and(TrackingState::forEvent('P_KWD')?->isAwaitingPickup())->toBeTrue()
        ->and(TrackingState::forEvent('P_A')?->isAwaitingPickup())->toBeTrue()
        ->and(TrackingState::forEvent('P_NAD'))->toBe(TrackingState::Posted)
        ->and(TrackingState::forEvent('P_UNKNOWN'))->toBeNull()
        ->and(TrackingState::forEvent(null))->toBeNull()
        ->and(TrackingState::Delivered->isDelivered())->toBeTrue()
        ->and(TrackingState::InTransit->isDelivered())->toBeFalse()
        ->and(count(TrackingState::EVENTS))->toBe(45);
});

it('maps statuses of the tracking service and of envelopes', function (): void {
    expect(TrackingStatus::fromCode(-1))->toBe(TrackingStatus::NotFound)
        ->and(TrackingStatus::fromCode(7))->toBe(TrackingStatus::OtherError)
        ->and(TrackingStatus::fromCode(null))->toBe(TrackingStatus::OtherError)
        ->and(TrackingStatus::FoundWithDuplicates->hasData())->toBeTrue()
        ->and(TrackingStatus::NoEventsInPeriod->hasData())->toBeFalse()
        ->and(EnvelopeStatus::from('BLEDNY')->isFailed())->toBeTrue()
        ->and(EnvelopeStatus::Accepted->isFailed())->toBeFalse();
});

it('reads a point with its location, opening hours and pickup flags', function (): void {
    $point = Point::fromSoap([
        '@id' => '536966', '@prefixNazwy' => 'ZPO', '@nazwa' => 'Pocztex Automat - Pocztex', '@wojewodztwo' => 'mazowieckie', '@powiat' => 'Warszawa',
        '@miejsce' => 'Warszawa', '@kodPocztowy' => '00904', '@miejscowosc' => 'Warszawa', '@ulica' => 'Dzikich Jabłoni', '@numerDomu' => '4A',
        '@powiadomienieSMS' => 'true', '@punktWydaniaPrzesylkiBiznesowej' => 'true', '@siecPlacowek' => 'AUTOMAT POCZTEX', '@idZPO' => 'APM-803',
        'lokalizacjaGeograficzna' => ['dlugosc' => ['@dec' => '21.0132'], 'szerokosc' => ['@dec' => '52.2086']],
        'godzinyPracy' => ['sobota' => ['od' => '00:00:00', 'do' => '23:59:00'], 'robocze' => [['od' => '08:00:00', 'do' => '12:00:00'], ['od' => '13:00:00', 'do' => '18:00:00']]],
        'typ' => 'AUTOMAT', 'rodzajPlatnosci' => ['CARD', 'ONLINE'], 'funkcja' => 'NADAWCZO-ODDAWCZA', 'maksymalnaKwotaPobrania' => '2436',
    ]);

    expect($point->id)->toBe(536966)
        ->and($point->postalCode)->toBe('00-904')
        ->and($point->latitude)->toBe(52.2086)
        ->and($point->longitude)->toBe(21.0132)
        ->and($point->isLocker())->toBeTrue()
        ->and($point->pickupPoint)->toBeTrue()
        ->and($point->maxCashOnDelivery)->toBe(2436.0)
        ->and($point->paymentMethods)->toBe(['CARD', 'ONLINE'])
        ->and($point->openingHours['sobota'])->toBe([['from' => '00:00:00', 'to' => '23:59:00']])
        ->and($point->openingHours['robocze'])->toHaveCount(2)
        ->and($point->externalId)->toBe('APM-803');
});
