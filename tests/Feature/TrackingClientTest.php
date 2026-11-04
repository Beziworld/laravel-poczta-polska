<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Enums\TrackingState;
use Beziworld\PocztaPolska\Enums\TrackingStatus;
use Beziworld\PocztaPolska\Exceptions\AuthenticationFailed;
use Beziworld\PocztaPolska\Exceptions\TrackingException;
use Beziworld\PocztaPolska\Facades\PocztaPolska;
use Beziworld\PocztaPolska\Tests\TestCase;
use Beziworld\PocztaPolska\TrackingClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function ttEvent(string $code, string $name, string $time, bool $final = false): string
{
    return '<ax21:zdarzenie><ax21:czas>' . $time . '</ax21:czas><ax21:jednostka><ax21:daneSzczegolowe><ax21:miejscowosc>Warszawa</ax21:miejscowosc><ax21:pna>00-940</ax21:pna></ax21:daneSzczegolowe>'
        . '<ax21:nazwa>UP Warszawa 1</ax21:nazwa></ax21:jednostka><ax21:kod>' . $code . '</ax21:kod><ax21:konczace>' . ($final ? 'true' : 'false') . '</ax21:konczace><ax21:nazwa>' . $name . '</ax21:nazwa>'
        . '<ax21:przyczyna xsi:nil="true"/></ax21:zdarzenie>';
}

function ttShipment(string $number, string $events, int $status = 0): string
{
    return '<ax21:danePrzesylki><ax21:dataNadania>2026-11-02</ax21:dataNadania><ax21:format>M</ax21:format><ax21:kodKrajuNadania>PL</ax21:kodKrajuNadania><ax21:kodKrajuPrzezn>PL</ax21:kodKrajuPrzezn>'
        . '<ax21:kodRodzPrzes>PX</ax21:kodRodzPrzes><ax21:masa>1.0</ax21:masa><ax21:numer>' . $number . '</ax21:numer>'
        . '<ax21:proceduraSerwis><ax21:przesylkiPowiazane><ax21:przesylkaPowiazana><ax21:nrPrzesylkiPowiazanej>PX2</ax21:nrPrzesylkiPowiazanej></ax21:przesylkaPowiazana></ax21:przesylkiPowiazane></ax21:proceduraSerwis>'
        . '<ax21:rodzPrzes>Pocztex Kurier</ax21:rodzPrzes><ax21:urzadNadania><ax21:nazwa>UP Kraków 1</ax21:nazwa></ax21:urzadNadania><ax21:zakonczonoObsluge>' . (str_contains($events, '<ax21:konczace>true') ? 'true' : 'false') . '</ax21:zakonczonoObsluge>'
        . '<ax21:zdarzenia>' . $events . '</ax21:zdarzenia></ax21:danePrzesylki><ax21:numer>' . $number . '</ax21:numer><ax21:status>' . $status . '</ax21:status>';
}

it('says hello with a WS-Security UsernameToken using the public credentials by default', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('witaj', 'Witaj Jan!'))]);

    expect(PocztaPolska::tracking()->hello('Jan'))->toBe('Witaj Jan!')
        ->and(PocztaPolska::connection()->config()->usesPublicTrackingAccount())->toBeTrue();

    Http::assertSent(static fn(Request $request): bool => $request->hasHeader('SOAPAction', '"urn:witaj"')
        && TestCase::at($request, '//wsse:Security/wsse:UsernameToken/wsse:Username') === 'sledzeniepp'
        && TestCase::at($request, '//wsse:Security/wsse:UsernameToken/wsse:Password') === 'PPSA'
        && TestCase::at($request, '//wsse:Security/@soapenv:mustUnderstand') === '1'
        && TestCase::at($request, '//wsu:Created') !== ''
        && TestCase::at($request, '/soapenv:Envelope/soapenv:Body/sle:witaj/sle:imie') === 'Jan');
});

it('tracks a delivered shipment with typed events', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkePl', ttShipment('PX1', ttEvent('P_NAD', 'Nadanie przesyłki', '2026-11-02 14:31') . ttEvent('P_D', 'Doręczona', '2026-11-03 10:05', true))))]);

    $tracked = app(TrackingClient::class)->track(' PX1 ');

    expect($tracked->found())->toBeTrue()
        ->and($tracked->number)->toBe('PX1')
        ->and($tracked->status)->toBe(TrackingStatus::Found)
        ->and($tracked->serviceName)->toBe('Pocztex Kurier')
        ->and($tracked->postedOn?->toDateString())->toBe('2026-11-02')
        ->and($tracked->postingOffice)->toBe('UP Kraków 1')
        ->and($tracked->weight)->toBe(1.0)
        ->and($tracked->finished)->toBeTrue()
        ->and($tracked->relatedNumbers)->toBe(['PX2'])
        ->and($tracked->events)->toHaveCount(2)
        ->and($tracked->events[0]->state())->toBe(TrackingState::Posted)
        ->and($tracked->events[0]->unit)->toBe('UP Warszawa 1')
        ->and($tracked->events[0]->unitPostalCode)->toBe('00-940')
        ->and($tracked->lastEvent()?->code)->toBe('P_D')
        ->and($tracked->lastEvent()?->final)->toBeTrue()
        ->and($tracked->lastEvent()?->occurredAt?->format('Y-m-d H:i'))->toBe('2026-11-03 10:05')
        ->and($tracked->isDelivered())->toBeTrue()
        ->and($tracked->isAwaitingPickup())->toBeFalse();

    Http::assertSent(static fn(Request $request): bool => $request->hasHeader('SOAPAction', '"urn:sprawdzPrzesylkePl"')
        && TestCase::at($request, '//sle:sprawdzPrzesylkePl/sle:numer') === 'PX1');
});

it('recognises a shipment waiting for pickup at a point', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkePl', ttShipment('PX1', ttEvent('P_NAD', 'Nadanie', '2026-11-02 14:31') . ttEvent('P_PWP', 'Przesyłka oczekuje na odbiór', '2026-11-03 09:00') . ttEvent('X_NEW', 'Nowe zdarzenie', 'bad date'))))]);

    $tracked = PocztaPolska::tracking()->track('PX1');

    expect($tracked->isAwaitingPickup())->toBeTrue()
        ->and($tracked->state())->toBe(TrackingState::ReadyForPickup)
        ->and($tracked->lastEvent()?->state())->toBeNull()
        ->and($tracked->lastEvent()?->occurredAt)->toBeNull()
        ->and($tracked->lastEvent()?->time)->toBe('bad date');
});

it('returns a not found shipment without throwing', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkePl', '<ax21:danePrzesylki xsi:nil="true"/><ax21:numer>testp0</ax21:numer><ax21:status>-1</ax21:status>'))]);

    $tracked = PocztaPolska::tracking()->track('testp0');

    expect($tracked->found())->toBeFalse()
        ->and($tracked->status)->toBe(TrackingStatus::NotFound)
        ->and($tracked->events)->toBe([])
        ->and($tracked->lastEvent())->toBeNull()
        ->and($tracked->state())->toBeNull()
        ->and($tracked->isDelivered())->toBeFalse();
});

it('uses the English operations when configured', function (): void {
    config()->set('poczta-polska.tracking.language', 'en');
    PocztaPolska::purge();
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylke', '<ax21:numer>X</ax21:numer><ax21:status>-2</ax21:status>'))]);

    expect(PocztaPolska::tracking()->track('X')->status)->toBe(TrackingStatus::InvalidNumber);

    Http::assertSent(static fn(Request $request): bool => $request->hasHeader('SOAPAction', '"urn:sprawdzPrzesylke"'));
});

it('tracks several shipments in one request with own credentials', function (): void {
    config()->set('poczta-polska.tracking', ['username' => 'sklep-tt', 'password' => 'secret']);
    PocztaPolska::purge();
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkiPl', '<ax21:przesylki><ax21:przesylka>' . ttShipment('PX1', ttEvent('P_D', 'Doręczona', '2026-11-03 10:05', true))
        . '</ax21:przesylka><ax21:przesylka><ax21:danePrzesylki xsi:nil="true"/><ax21:numer>PX9</ax21:numer><ax21:status>-1</ax21:status></ax21:przesylka></ax21:przesylki><ax21:status>0</ax21:status>'))]);

    $tracked = PocztaPolska::tracking()->trackMany(['PX1', 'PX9']);

    expect($tracked)->toHaveCount(2)
        ->and($tracked[0]->isDelivered())->toBeTrue()
        ->and($tracked[1]->found())->toBeFalse()
        ->and(PocztaPolska::connection()->config()->usesPublicTrackingAccount())->toBeFalse();

    Http::assertSent(static fn(Request $request): bool => TestCase::at($request, '//wsse:Username') === 'sklep-tt'
        && TestCase::xpath($request)->query('//sle:sprawdzPrzesylkiPl/sle:numer')?->length === 2);
});

it('limits a batch to a date range', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkiOdDoPl', '<ax21:przesylki xsi:nil="true"/><ax21:status>0</ax21:status>'))]);

    expect(PocztaPolska::tracking()->trackMany(['PX1'], new DateTimeImmutable('2026-10-01'), new DateTimeImmutable('2026-10-31')))->toBe([]);

    Http::assertSent(static fn(Request $request): bool => $request->hasHeader('SOAPAction', '"urn:sprawdzPrzesylkiOdDoPl"')
        && TestCase::at($request, '//sle:odDnia') === '2026-10-01'
        && TestCase::at($request, '//sle:doDnia') === '2026-10-31');
});

it('throws a TrackingException with the batch status', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkiPl', '<ax21:przesylki xsi:nil="true"/><ax21:status>-1</ax21:status>'))]);

    try {
        PocztaPolska::tracking()->trackMany(['A', 'B']);
        $this->fail('Expected an exception.');
    } catch (TrackingException $exception) {
        expect($exception->errorNumber())->toBe(-1)
            ->and($exception->operation())->toBe('sprawdzPrzesylkiPl')
            ->and($exception->getMessage())->toContain('too many shipments');
    }
});

it('calls diagnostic operations with an empty body', function (): void {
    Http::fake(static fn(Request $request) => Http::response(TestCase::tt(
        $request->hasHeader('SOAPAction', '"urn:wersja"') ? 'wersja' : 'maksymalnaLiczbaPrzesylek',
        $request->hasHeader('SOAPAction', '"urn:wersja"') ? '2.0' : '1',
    )));

    expect(PocztaPolska::tracking()->version())->toBe('2.0')
        ->and(PocztaPolska::tracking()->maxShipments())->toBe(1);

    Http::assertSent(static fn(Request $request): bool => str_contains($request->body(), '<soapenv:Body/>'));
});

it('maps the WS-Security fault to AuthenticationFailed', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::fault('WSDoAllReceiver: security processing failed'), 500)]);

    PocztaPolska::tracking()->hello();
})->throws(AuthenticationFailed::class, 'The tracking service rejected the credentials');

it('maps other faults to TrackingException', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::fault(' decoding error; illegal input parameter value(s)', 'soapenv:Client'), 400)]);

    try {
        PocztaPolska::tracking()->version();
        $this->fail('Expected an exception.');
    } catch (TrackingException $exception) {
        expect($exception->httpStatus())->toBe(400)
            ->and($exception->getMessage())->toContain('illegal input parameter');
    }
});
