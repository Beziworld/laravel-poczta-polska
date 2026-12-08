<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Events\ShipmentStatusChanged;
use Beziworld\PocztaPolska\Facades\PocztaPolska;
use Beziworld\PocztaPolska\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function trackedWith(string ...$events): string
{
    $xml = '';

    foreach ($events as $index => $code) {
        $xml .= ttEvent($code, 'Zdarzenie ' . $code, '2026-11-0' . ($index + 1) . ' 10:00', $code === 'P_D');
    }

    return TestCase::tt('sprawdzPrzesylkePl', ttShipment('PX1', $xml));
}

final class UndeliveredPocztaShipments
{
    public function __invoke(): iterable
    {
        return ['PX1', ' ', 'PX1', 'PX2'];
    }
}

beforeEach(function (): void {
    config()->set('poczta-polska.retry.sleep', 1);
    config()->set('cache.default', 'array');
    PocztaPolska::purge();
    Event::fake([ShipmentStatusChanged::class]);
});

it('dispatches the first sighting and then only changes', function (): void {
    Http::fake([TestCase::TRACKING => Http::sequence()
        ->push(trackedWith('P_NAD'))
        ->push(trackedWith('P_NAD'))
        ->push(trackedWith('P_NAD', 'P_D'))]);

    $this->artisan('poczta-polska:track', ['numbers' => ['PX1']])->expectsOutputToContain('1 status change(s)')->assertSuccessful();
    $this->artisan('poczta-polska:track', ['numbers' => ['PX1']])->expectsOutputToContain('0 status change(s)')->assertSuccessful();
    $this->artisan('poczta-polska:track', ['numbers' => ['PX1'], '-v' => true])->expectsOutputToContain('PX1: P_NAD → P_D')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'PX1'
        && $event->previousStatus === null && $event->status() === 'P_NAD' && ! $event->isDelivered());
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === 'P_NAD'
        && $event->isDelivered() && $event->event->name === 'Zdarzenie P_D');
});

it('skips shipments that are not found', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::tt('sprawdzPrzesylkePl', '<ax21:danePrzesylki xsi:nil="true"/><ax21:numer>PX1</ax21:numer><ax21:status>-1</ax21:status>'))]);

    $this->artisan('poczta-polska:track', ['numbers' => ['PX1']])->assertSuccessful();

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('tracks the numbers of the configured resolver with the credentials of a connection', function (): void {
    config()->set('poczta-polska.tracking.resolver', UndeliveredPocztaShipments::class);
    config()->set('poczta-polska.connections.warehouse', ['tracking' => ['username' => 'tt-magazyn', 'password' => 'tt-haslo']]);
    Http::fake([TestCase::TRACKING => Http::response(trackedWith('P_NAD'))]);

    $this->artisan('poczta-polska:track', ['--connection' => 'warehouse'])->expectsOutputToContain('Checked 2 shipment(s), 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Http::assertSent(fn(Request $request): bool => str_contains($request->body(), 'tt-magazyn'));
});

it('reports errors per number and keeps going', function (): void {
    Http::fake([TestCase::TRACKING => Http::sequence()
        ->push(TestCase::fault('Internal error'), 500)
        ->push(trackedWith('P_D'))]);

    $this->artisan('poczta-polska:track', ['numbers' => ['BAD', 'PX2']])
        ->expectsOutputToContain('BAD: ')
        ->expectsOutputToContain('1 status change(s)')
        ->assertFailed();

    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === 'PX2');
});

it('requires numbers or a resolver', function (): void {
    $this->artisan('poczta-polska:track')->expectsOutputToContain('poczta-polska.tracking.resolver')->assertFailed();

    config()->set('poczta-polska.tracking.resolver', stdClass::class);

    $this->artisan('poczta-polska:track')->expectsOutputToContain('must be an invokable class')->assertFailed();
});

it('keeps the status for the next run when a listener fails', function (): void {
    Event::fake(['none']);
    Event::listen(ShipmentStatusChanged::class, fn() => throw new RuntimeException('listener failed'));
    Http::fake([TestCase::TRACKING => Http::response(trackedWith('P_D'))]);

    $this->artisan('poczta-polska:track', ['numbers' => ['PX1']])->expectsOutputToContain('PX1: listener failed')->assertFailed();

    expect(cache()->get('poczta-polska:tracking:PX1'))->toBeNull();
});
