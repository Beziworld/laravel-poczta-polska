<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\Exceptions\ApiException;
use Beziworld\PocztaPolska\Exceptions\ConnectionFailed;
use Beziworld\PocztaPolska\Exceptions\TrackingException;
use Beziworld\PocztaPolska\Facades\PocztaPolska;
use Beziworld\PocztaPolska\PocztaPolskaManager;
use Beziworld\PocztaPolska\Support\HttpLogger;
use Beziworld\PocztaPolska\Support\RetryPolicy;
use Beziworld\PocztaPolska\Testing\PocztaPolskaFake;
use Beziworld\PocztaPolska\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('poczta-polska.retry.sleep', 1);
    PocztaPolska::purge();
});

it('retries transient failures of read-only e-Nadawca operations', function (): void {
    Http::fake([TestCase::SANDBOX => Http::sequence()
        ->push('Bad gateway', 502)
        ->push(TestCase::en('hello', '<out>ok</out>'))]);

    expect(PocztaPolska::hello())->toBe('ok');

    Http::assertSentCount(2);
});

it('retries tracking requests', function (): void {
    Http::fake([TestCase::TRACKING => Http::sequence()
        ->push('Service unavailable', 503)
        ->push(TestCase::tt('witaj', 'Witaj Jan!'))]);

    expect(PocztaPolska::tracking()->hello('Jan'))->toBe('Witaj Jan!');

    Http::assertSentCount(2);
});

it('never retries operations that change data', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response('Service unavailable', 503)]);

    expect(fn() => PocztaPolska::sendEnvelope())->toThrow(ApiException::class)
        ->and(fn() => PocztaPolska::clearEnvelope())->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('does not retry SOAP faults', function (): void {
    Http::fake([TestCase::TRACKING => Http::response(TestCase::fault('Internal error'), 500)]);

    expect(fn() => PocztaPolska::tracking()->version())->toThrow(TrackingException::class, 'Internal error');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts and can be configured per connection', function (): void {
    config()->set('poczta-polska.retry.attempts', 2);
    config()->set('poczta-polska.connections.warehouse', ['username' => 'magazyn', 'password' => 'Magazyn1', 'retry' => ['attempts' => 1]]);
    Http::fake([TestCase::SANDBOX => Http::response('Bad gateway', 502)]);

    expect(fn() => PocztaPolska::hello())->toThrow(ApiException::class);
    Http::assertSentCount(2);

    expect(fn() => PocztaPolska::connection('warehouse')->hello())->toThrow(ApiException::class);
    Http::assertSentCount(3);
});

it('retries connection errors and wraps the last one', function (): void {
    $attempts = 0;
    Http::fake(function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    });

    expect(fn() => PocztaPolska::guids())->toThrow(ConnectionFailed::class, 'timed out')
        ->and($attempts)->toBe(3);
});

it('classifies transient failures', function (): void {
    $response = fn(string $body, int $status): RequestException => new RequestException(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response($status, [], $body)));

    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient($response('', 503)))->toBeTrue()
        ->and(RetryPolicy::isTransient($response(TestCase::fault('x'), 500)))->toBeFalse()
        ->and(RetryPolicy::isTransient($response('', 401)))->toBeFalse()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests of every connection without credentials', function (): void {
    config()->set('poczta-polska.log.channel', 'pp-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Poczta Polska e-Nadawca API request'
        && $context['url'] === TestCase::SANDBOX
        && $context['status'] === 200
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'Haslo123'));
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message): bool => $message === 'Poczta Polska tracking API request');
    Log::shouldReceive('channel')->with('pp-test')->andReturn($logger);
    PocztaPolska::fake();

    app()->forgetInstance(PocztaPolskaManager::class);
    PocztaPolska::clearResolvedInstances();

    expect(PocztaPolska::hello())->toBe('pong')
        ->and(PocztaPolska::tracking()->hello())->toBe('Witaj Poczta Polska!');
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/websrv/?password=abc&wsdl'))->toBe('https://api.test/websrv/?password=***&wsdl');
});

it('adds a section to the about command', function (): void {
    config()->set('poczta-polska.connections', ['default' => [], 'warehouse' => ['username' => 'magazyn']]);

    Artisan::call('about', ['--only' => 'poczta_polska', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['poczta_polska'])->toMatchArray([
        'default_connection' => 'default',
        'connections' => 2,
        'environment' => 'sandbox',
        'tracking_account' => 'public',
        'tracking_resolver' => 'none',
        'log_channel' => 'none',
    ])
        ->and($about['poczta_polska']['e-nadawca_credentials'] ?? $about['poczta_polska']['e_nadawca_credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('Haslo123');
});

it('pings e-Nadawca for a connection', function (): void {
    config()->set('poczta-polska.connections.warehouse', ['username' => 'magazyn', 'password' => 'Magazyn1']);
    PocztaPolska::fake();

    $this->artisan('poczta-polska:ping')->expectsOutputToContain('the service answered "pong"')->assertSuccessful();
    $this->artisan('poczta-polska:ping', ['--connection' => 'warehouse'])->expectsOutputToContain('connection "warehouse"')->assertSuccessful();

    PocztaPolska::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization', 'Basic ' . base64_encode('magazyn:Magazyn1')));
});

it('reports a failed ping', function (): void {
    Http::fake([TestCase::SANDBOX => Http::response('', 401)]);

    $this->artisan('poczta-polska:ping')->expectsOutputToContain('rejected the credentials')->assertFailed();
    $this->artisan('poczta-polska:ping', ['--connection' => 'missing'])->expectsOutputToContain('missing')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    PocztaPolska::fake();

    $added = PocztaPolska::addShipment(courierShipment());
    $envelope = PocztaPolska::sendEnvelope();
    $tracked = PocztaPolska::tracking()->track($added->trackingNumber ?? '');

    expect($added->trackingNumber)->toBe(PocztaPolskaFake::TRACKING_NUMBER)
        ->and(PocztaPolska::labels($added->guid))->toStartWith('%PDF')
        ->and($envelope->id ?? null)->not->toBeNull()
        ->and(PocztaPolska::guids())->toBe([PocztaPolskaFake::GUID])
        ->and($tracked->found())->toBeTrue()
        ->and($tracked->isDelivered())->toBeTrue();

    PocztaPolska::assertShipmentCreated(fn(string $body): bool => str_contains($body, 'Młyńska'));
    PocztaPolska::assertLabelRequested($added->guid);
    PocztaPolska::assertEnvelopeSent();
    PocztaPolska::assertSentCount(5);
    expect(PocztaPolska::recorded())->toHaveCount(5);
});

it('fakes production and connection-specific endpoints and unknown operations', function (): void {
    config()->set('poczta-polska.connections.warehouse', ['username' => 'magazyn', 'password' => 'Magazyn1', 'sandbox' => false]);
    config()->set('poczta-polska.connections.custom', ['username' => 'custom', 'password' => 'Custom123', 'endpoint' => 'https://proxy.example.com/websrv/']);
    PocztaPolska::fake();

    expect(PocztaPolska::connection('warehouse')->hello())->toBe('pong')
        ->and(PocztaPolska::connection('custom')->hello())->toBe('pong')
        ->and(fn() => PocztaPolska::buffers())->toThrow(ApiException::class, 'No fake response for getEnvelopeBuforList');

    PocztaPolska::assertSent(fn(Request $request): bool => $request->url() === TestCase::PRODUCTION);
    PocztaPolska::assertSent(fn(Request $request): bool => $request->url() === 'https://proxy.example.com/websrv/');
    PocztaPolska::assertSentCount(3);
});

it('accepts response overrides', function (): void {
    PocztaPolska::fake([
        'hello' => '<out>overridden</out>',
        'wersja' => fn(Request $request) => Http::response(TestCase::tt('wersja', '2.0')),
    ]);

    expect(PocztaPolska::hello())->toBe('overridden')
        ->and(PocztaPolska::tracking()->version())->toBe('2.0');
});

it('fails assertions when nothing matches', function (): void {
    PocztaPolska::fake();
    PocztaPolska::assertNothingSent();
    PocztaPolska::assertNotSent();

    PocztaPolska::labels('OTHER');

    expect(fn() => PocztaPolska::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => PocztaPolska::assertLabelRequested(PocztaPolskaFake::GUID))->toThrow(AssertionFailedError::class)
        ->and(fn() => PocztaPolska::assertEnvelopeSent())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    PocztaPolska::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    PocztaPolska::assertNothingSent();
});
