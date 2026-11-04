<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Data\Address;
use Beziworld\PocztaPolska\Data\CashOnDelivery;
use Beziworld\PocztaPolska\Data\PocztexCourier;
use Beziworld\PocztaPolska\Data\PostalParcel;
use Beziworld\PocztaPolska\Enums\EnvelopeStatus;
use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Enums\PrintFormat;
use Beziworld\PocztaPolska\Enums\PrintKind;
use Beziworld\PocztaPolska\Enums\PrintResolution;
use Beziworld\PocztaPolska\Exceptions\ApiException;
use Beziworld\PocztaPolska\Exceptions\AuthenticationFailed;
use Beziworld\PocztaPolska\Exceptions\ConnectionFailed;
use Beziworld\PocztaPolska\Exceptions\InvalidConfiguration;
use Beziworld\PocztaPolska\Exceptions\PocztaPolskaException;
use Beziworld\PocztaPolska\Facades\PocztaPolska;
use Beziworld\PocztaPolska\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const SHIPMENT_GUID = '26DAD48809B7F19F225F5D1F111B55BB';

function courierShipment(?string $guid = SHIPMENT_GUID): PocztexCourier
{
    return new PocztexCourier(
        receiver: new Address('Adam Kowalski', 'Młyńska', '12B', 'Warszawa', '00-006', email: 'adam@example.com', mobile: '784123048'),
        weight: 1000,
        format: PocztexFormat::M,
        cashOnDelivery: new CashOnDelivery(320, '25101000000000000000000000', 'Order 1'),
        contents: 'klocki',
        pickupPoint: 536966,
        guid: $guid,
    );
}

it('calls hello on the sandbox endpoint with Basic auth and the SOAPAction header', function (): void {
    TestCase::fakeEn(['hello' => TestCase::en('hello', '<out>Hello world</out>')]);

    expect(PocztaPolska::hello('world'))->toBe('Hello world');

    Http::assertSent(static fn(Request $request): bool => $request->url() === TestCase::SANDBOX
        && $request->hasHeader('Authorization', 'Basic ' . base64_encode('sklep:Haslo123'))
        && $request->hasHeader('SOAPAction', 'http://e-nadawca.poczta-polska.pl/hello')
        && str_contains($request->header('Content-Type')[0] ?? '', 'text/xml')
        && TestCase::at($request, '/soapenv:Envelope/soapenv:Body/ns1:hello/in') === 'world');
});

it('uses the production endpoint outside the sandbox', function (): void {
    config()->set('poczta-polska.sandbox', false);
    TestCase::fakeEn(['hello' => TestCase::en('hello', '<out>ok</out>')]);

    PocztaPolska::hello();

    Http::assertSent(static fn(Request $request): bool => $request->url() === TestCase::PRODUCTION);
});

it('clears the active envelope buffer', function (): void {
    TestCase::fakeEn(['clearEnvelope' => TestCase::en('clearEnvelope', '<retval>true</retval>')]);

    expect(PocztaPolska::clearEnvelope())->toBeTrue();

    Http::assertSent(static fn(Request $request): bool => ! str_contains($request->body(), 'idBufor'));
});

it('adds a Pocztex Kurier shipment with xsi:type, attributes, COD and a pickup point', function (): void {
    TestCase::fakeEn(['addShipment' => TestCase::en('addShipment', '<retval numerNadania="PX6000279796" guid="' . SHIPMENT_GUID . '"/>')]);

    $added = PocztaPolska::addShipment(courierShipment(), 42);

    expect($added->trackingNumber)->toBe('PX6000279796')
        ->and($added->guid)->toBe(SHIPMENT_GUID)
        ->and($added->isSuccessful())->toBeTrue();

    Http::assertSent(static function (Request $request): bool {
        $item = '/soapenv:Envelope/soapenv:Body/ns1:addShipment/przesylki';

        return TestCase::at($request, $item . '/@xsi:type') === 'ns1:pocztex2021KurierType'
            && TestCase::at($request, $item . '/@guid') === SHIPMENT_GUID
            && TestCase::at($request, $item . '/adres/@nazwa') === 'Adam Kowalski'
            && TestCase::at($request, $item . '/adres/@kodPocztowy') === '00-006'
            && TestCase::at($request, $item . '/masa') === '1000'
            && TestCase::at($request, $item . '/format') === 'M'
            && TestCase::at($request, $item . '/pobranie/@kwotaPobrania') === '32000'
            && TestCase::at($request, $item . '/pobranie/@sposobPobrania') === 'RACHUNEK_BANKOWY'
            && TestCase::at($request, $item . '/punktOdbioru/@id') === '536966'
            && TestCase::at($request, $item . '/zawartosc/zawartoscInna') === 'klocki'
            && TestCase::at($request, '/soapenv:Envelope/soapenv:Body/ns1:addShipment/idBufor') === '42';
    });
});

it('generates GUIDs for shipments without one and reports per-shipment errors', function (): void {
    Http::fake(static function (Request $request) {
        $guids = [];

        foreach (TestCase::xpath($request)->query('//przesylki/@guid') ?: [] as $attribute) {
            $guids[] = $attribute->nodeValue;
        }

        return Http::response(TestCase::en('addShipment', '<retval guid="' . $guids[1] . '"><error errorNumber="84125" errorDesc="Niedozwolony format" guid="' . $guids[1] . '"/></retval>'
            . '<retval numerNadania="00159007738099827991" guid="' . $guids[0] . '"><error errorNumber="0" errorDesc="Informacja"/></retval>'));
    });

    $results = PocztaPolska::addShipments([new PostalParcel(courierShipment()->receiver, weight: 500), courierShipment(null)]);

    expect($results)->toHaveCount(2)
        ->and($results[0]->trackingNumber)->toBe('00159007738099827991')
        ->and($results[0]->isSuccessful())->toBeTrue()
        ->and($results[0]->guid)->toMatch('/^[0-9A-F]{32}$/')
        ->and($results[1]->isSuccessful())->toBeFalse()
        ->and($results[1]->errors[0]->number)->toBe(84125);
});

it('throws an ApiException with the error number when a single shipment is rejected', function (): void {
    TestCase::fakeEn(['addShipment' => TestCase::en('addShipment', '<retval guid="' . SHIPMENT_GUID . '"><error errorNumber="84048" errorDesc="Kwota pobrania dla wybranego punktu musi być z zakresu: 0.01 - 2436.00 zł" guid="' . SHIPMENT_GUID . '"/>'
        . '<error errorNumber="84127" errorDesc="Usługa Ostrożnie nie jest dostępna" guid="' . SHIPMENT_GUID . '"/></retval>')]);

    try {
        PocztaPolska::addShipment(courierShipment());
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception)->toBeInstanceOf(PocztaPolskaException::class)
            ->and($exception->errorNumber())->toBe(84048)
            ->and($exception->operation())->toBe('addShipment')
            ->and($exception->apiErrors())->toHaveCount(2)
            ->and($exception->apiErrors()[1]->guid)->toBe(SHIPMENT_GUID)
            ->and($exception->getMessage())->toContain('84127: Usługa Ostrożnie');
    }
});

it('rejects an empty or oversized shipment list before calling the API', function (): void {
    PocztaPolska::addShipments([]);
})->throws(InvalidArgumentException::class, 'from 1 to 500');

it('downloads labels as one PDF with the configured format', function (): void {
    TestCase::fakeEn(['getPrintForParcel' => TestCase::en('getPrintForParcel', '<printResult><print>' . base64_encode('%PDF-1.4 label') . '</print></printResult>')]);

    expect(PocztaPolska::labels(SHIPMENT_GUID))->toBe('%PDF-1.4 label');

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//ns1:getPrintForParcel/guid') === SHIPMENT_GUID
        && TestCase::at($request, '//ns1:getPrintForParcel/type/kind') === 'ADDRESS_LABEL'
        && TestCase::at($request, '//ns1:getPrintForParcel/type/method') === 'ALL_PARCELS_IN_ONE_FILE'
        && TestCase::at($request, '//ns1:getPrintForParcel/type/format') === 'PDF_FORMAT'
        && ! str_contains($request->body(), 'resolution'));
});

it('prints separate ZPL documents per shipment', function (): void {
    TestCase::fakeEn(['getPrintForParcel' => TestCase::en('getPrintForParcel', '<printResult><guid>A</guid><print>' . base64_encode('^XA1') . '</print></printResult><printResult><guid>B</guid><print>' . base64_encode('^XA2') . '</print></printResult>')]);

    $labels = PocztaPolska::prints(['A', 'B'], PrintKind::AddressLabelByGuid, true, PrintFormat::Zpl, PrintResolution::Dpi300);

    expect($labels)->toHaveCount(2)
        ->and($labels[1]->guid)->toBe('B')
        ->and($labels[1]->content)->toBe('^XA2');

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//type/method') === 'EACH_PARCEL_SEPARATELY'
        && TestCase::at($request, '//type/resolution') === 'DPI_300'
        && TestCase::at($request, '//type/kind') === 'ADDRESS_LABEL_BY_GUID');
});

it('throws when printing fails', function (): void {
    TestCase::fakeEn(['getPrintForParcel' => TestCase::en('getPrintForParcel', '<error errorNumber="11001" errorDesc="Nie znaleziono przesyłki" guid="X"/>')]);

    PocztaPolska::labels('X');
})->throws(ApiException::class, '11001: Nie znaleziono przesyłki');

it('sends the envelope to the configured posting office', function (): void {
    TestCase::fakeEn(['sendEnvelope' => TestCase::en('sendEnvelope', '<idEnvelope>987654</idEnvelope><envelopeStatus>WYSLANY</envelopeStatus><envelopeFilename>EN_987654.xml</envelopeFilename>')]);

    $envelope = PocztaPolska::sendEnvelope();

    expect($envelope->id)->toBe(987654)
        ->and($envelope->status)->toBe(EnvelopeStatus::Sent)
        ->and($envelope->filename)->toBe('EN_987654.xml');

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//ns1:sendEnvelope/urzadNadania') === '260578');
});

it('throws when no envelope was created', function (): void {
    TestCase::fakeEn(['sendEnvelope' => TestCase::en('sendEnvelope', '<error errorNumber="11112" errorDesc="Planowana data nadania jest w przeszłości"/>')]);

    PocztaPolska::sendEnvelope(123456);
})->throws(ApiException::class, 'Planowana data nadania');

it('reads the envelope status and its short and full contents', function (): void {
    TestCase::fakeEn([
        'getEnvelopeStatus' => TestCase::en('getEnvelopeStatus', '<envelopeStatus>PRZYJETY</envelopeStatus>'),
        'getEnvelopeContentShort' => TestCase::en('getEnvelopeContentShort', '<przesylka guid="A" numerNadania="PX1" dataNadania="2026-11-04" razem="1999" pobranie="32000" status="POTWIERDZONA"/>'),
        'getEnvelopeContentFull' => TestCase::en('getEnvelopeContentFull', '<przesylka><przesylkaShort guid="A" numerNadania="PX1" status="NOWA"/><przesylkaFull guid="A"><masa>1000</masa></przesylkaFull></przesylka>'),
    ]);

    $short = PocztaPolska::envelopeContents(987654);
    $full = PocztaPolska::envelopeContents(987654, full: true);

    expect(PocztaPolska::envelopeStatus(987654))->toBe(EnvelopeStatus::Accepted)
        ->and($short[0]->trackingNumber)->toBe('PX1')
        ->and($short[0]->charge)->toBe(19.99)
        ->and($short[0]->cashOnDelivery)->toBe(320.0)
        ->and($short[0]->postedOn?->toDateString())->toBe('2026-11-04')
        ->and($short[0]->isConfirmed())->toBeTrue()
        ->and($full[0]->status)->toBe('NOWA')
        ->and($full[0]->details['masa'] ?? null)->toBe('1000');
});

it('downloads the posting book as PDF', function (): void {
    TestCase::fakeEn(['getOutboxBook' => TestCase::en('getOutboxBook', '<pdfContent>' . base64_encode('%PDF book') . '</pdfContent>')]);

    expect(PocztaPolska::outboxBook(987654))->toBe('%PDF book');
});

it('lists posting offices, contract cards, GUIDs and insurance levels', function (): void {
    TestCase::fakeEn([
        'getUrzedyNadania' => TestCase::en('getUrzedyNadania', '<urzedyNadania urzadNadania="260578" opis="UP Warszawa 1" nazwaWydruk="Warszawa 1"/>'),
        'getKarty' => TestCase::en('getKarty', '<karta idKarta="11" opis="Umowa" aktywna="true" typ="1"/><karta idKarta="12" aktywna="false"/>'),
        'getGuid' => TestCase::en('getGuid', '<guid>AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA</guid><guid>BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB</guid>'),
        'getUbezpieczeniaInfo' => TestCase::en('getUbezpieczeniaInfo', '<poziomyUbezpieczenia typPrzesylki="POCZTEX_2021" kwota="5000"/>'),
    ]);

    $offices = PocztaPolska::postingOffices();
    $cards = PocztaPolska::cards();

    expect($offices[0]->id)->toBe(260578)
        ->and($offices[0]->printName)->toBe('Warszawa 1')
        ->and($cards)->toHaveCount(2)
        ->and($cards[0]->active)->toBeTrue()
        ->and($cards[1]->active)->toBeFalse()
        ->and(PocztaPolska::guids(2))->toBe([str_repeat('A', 32), str_repeat('B', 32)])
        ->and(PocztaPolska::insuranceLevels()[0]->amount)->toBe(5000.0);
});

it('lists points of a voivodeship and filters pickup points', function (): void {
    TestCase::fakeEn(['getPlacowkiPocztowe' => TestCase::en('getPlacowkiPocztowe', '<placowka id="536966" nazwa="Pocztex Automat" punktWydaniaPrzesylkiBiznesowej="true" siecPlacowek="AUTOMAT POCZTEX"><typ>AUTOMAT</typ></placowka>'
        . '<placowka id="100" nazwa="UP Warszawa 1" punktWydaniaPrzesylkiBiznesowej="false"><typ>PUNKT</typ></placowka>')]);

    expect(PocztaPolska::points('14'))->toHaveCount(2)
        ->and(PocztaPolska::points(Beziworld\PocztaPolska\Enums\Voivodeship::Mazowieckie, pickupPointsOnly: true))->toHaveCount(1);

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//ns1:getPlacowkiPocztowe/idWojewodztwo') === '14');
});

it('reads points by PNI', function (): void {
    TestCase::fakeEn(['getPlacowkaPocztowa' => TestCase::en('getPlacowkaPocztowa', '<placowka id="536966" nazwa="Pocztex Automat"/>')]);

    expect(PocztaPolska::pointsByPni(536966)[0]->name)->toBe('Pocztex Automat');

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//ns1:getPlacowkaPocztowa/pni') === '536966');
});

it('creates and lists buffers', function (): void {
    TestCase::fakeEn([
        'createEnvelopeBufor' => TestCase::en('createEnvelopeBufor', '<createdBufor idBufor="77" dataNadania="2026-11-05" urzadNadania="260578" active="true"/>'),
        'getEnvelopeBuforList' => TestCase::en('getEnvelopeBuforList', '<bufor idBufor="77" active="true"><idKarta>11</idKarta></bufor>'),
    ]);

    $buffer = PocztaPolska::createBuffer(new DateTimeImmutable('2026-11-05'), description: 'Magazyn');

    expect($buffer->id)->toBe(77)
        ->and($buffer->postingDate?->toDateString())->toBe('2026-11-05')
        ->and(PocztaPolska::buffers()[0]->cardId)->toBe(11);

    Http::assertSent(static fn(Request $request): bool => ! str_contains($request->body(), 'createEnvelopeBufor')
        || (TestCase::at($request, '//bufor/@dataNadania') === '2026-11-05' && TestCase::at($request, '//bufor/@urzadNadania') === '260578' && TestCase::at($request, '//bufor/@opis') === 'Magazyn'));
});

it('maps HTTP 401 to AuthenticationFailed', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response('', 401)]);

    PocztaPolska::hello();
})->throws(AuthenticationFailed::class, 'e-Nadawca rejected the credentials');

it('maps SOAP faults to ApiException without retrying', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response(TestCase::fault('Internal error'), 500)]);

    try {
        PocztaPolska::addShipment(courierShipment());
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->httpStatus())->toBe(500)
            ->and($exception->errorNumber())->toBeNull()
            ->and($exception->getMessage())->toContain('Internal error');
    }

    Http::assertSentCount(1);
});

it('wraps connection errors', function (): void {
    Http::fake(static fn() => throw new ConnectionException('timed out'));

    PocztaPolska::sendEnvelope();
})->throws(ConnectionFailed::class, 'timed out');

it('requires e-Nadawca credentials only for e-Nadawca calls', function (): void {
    config()->set('poczta-polska.username', null);
    PocztaPolska::purge();

    PocztaPolska::hello();
})->throws(InvalidConfiguration::class, 'POCZTA_POLSKA_USERNAME');
