<?php

declare(strict_types=1);

use Beziworld\PocztaPolska\ENadawcaClient;
use Beziworld\PocztaPolska\Exceptions\InvalidConfiguration;
use Beziworld\PocztaPolska\Facades\PocztaPolska;
use Beziworld\PocztaPolska\PocztaPolskaConfig;
use Beziworld\PocztaPolska\PocztaPolskaManager;
use Beziworld\PocztaPolska\Tests\TestCase;
use Beziworld\PocztaPolska\TrackingClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('resolves named connections over the shared options', function (): void {
    config()->set('poczta-polska.connections', [
        'default' => [],
        'warehouse' => ['username' => 'magazyn', 'password' => 'Magazyn1', 'posting_office' => 111, 'sandbox' => false, 'tracking' => ['username' => 'tt-magazyn', 'password' => 'x']],
    ]);

    $manager = app(PocztaPolskaManager::class);
    $warehouse = $manager->connection('warehouse');

    expect($manager->connectionNames())->toBe(['default', 'warehouse'])
        ->and($manager->connection())->toBe($manager->connection('default'))
        ->and($warehouse)->toBe($manager->connection('warehouse'))
        ->and($warehouse->connectionName())->toBe('warehouse')
        ->and($warehouse->config()->username)->toBe('magazyn')
        ->and($warehouse->config()->postingOffice)->toBe(111)
        ->and($warehouse->config()->endpoint())->toBe(TestCase::PRODUCTION)
        ->and($warehouse->config()->trackingUsername)->toBe('tt-magazyn')
        ->and($warehouse->config()->trackingInPolish)->toBeTrue()
        ->and($manager->connection()->config()->username)->toBe('sklep');
});

it('sends requests of a named connection with its own credentials', function (): void {
    config()->set('poczta-polska.connections.warehouse', ['username' => 'magazyn', 'password' => 'Magazyn1']);
    TestCase::fakeEn(['hello' => TestCase::en('hello', '<out>ok</out>')]);

    PocztaPolska::connection('warehouse')->hello();

    Http::assertSent(static fn(Request $request): bool => $request->hasHeader('Authorization', 'Basic ' . base64_encode('magazyn:Magazyn1')));
});

it('creates clients for runtime credentials', function (): void {
    $client = PocztaPolska::using(['username' => 'tenant', 'password' => 'Tenant123', 'label' => ['format' => 'ZPL']]);
    $direct = PocztaPolska::using(new PocztaPolskaConfig('other', 'Other1234'));

    expect($client->config()->username)->toBe('tenant')
        ->and($client->config()->sandbox)->toBeTrue()
        ->and($client->config()->postingOffice)->toBe(260578)
        ->and($client->config()->labelFormat->value)->toBe('ZPL_FORMAT')
        ->and($client->connectionName())->toBeNull()
        ->and($direct->config()->username)->toBe('other')
        ->and($client->tracking())->toBe($client->tracking());
});

it('rejects unknown connections', function (): void {
    PocztaPolska::connection('missing');
})->throws(InvalidConfiguration::class, 'connection "missing" is not defined');

it('supports a configuration without connections', function (): void {
    config()->set('poczta-polska.connections', []);
    $manager = app(PocztaPolskaManager::class);

    expect($manager->connectionNames())->toBe(['default'])
        ->and($manager->connection()->config()->username)->toBe('sklep');

    $manager->connection('other');
})->throws(InvalidConfiguration::class);

it('binds the clients of the default connection in the container and purges them', function (): void {
    $manager = app(PocztaPolskaManager::class);
    $first = $manager->connection();

    expect(app(ENadawcaClient::class))->toBe($first)
        ->and(app(TrackingClient::class))->toBe($first->tracking());

    $manager->purge('default');
    expect($manager->connection())->not->toBe($first);

    $manager->purge();
    expect($manager->getDefaultConnection())->toBe('default');
});

it('reports unknown methods called through the manager', function (): void {
    app(PocztaPolskaManager::class)->doesNotExist();
})->throws(BadMethodCallException::class);

it('falls back to defaults for invalid configuration values', function (): void {
    $config = PocztaPolskaConfig::fromArray(['timeout' => 'x', 'posting_office' => 'abc', 'label' => ['format' => 'nonsense', 'resolution' => 'dpi_203'], 'tracking' => ['language' => 'EN']]);

    expect($config->timeout)->toBe(60)
        ->and($config->postingOffice)->toBeNull()
        ->and($config->labelFormat->value)->toBe('PDF_FORMAT')
        ->and($config->labelResolution?->value)->toBe('DPI_203')
        ->and($config->trackingInPolish)->toBeFalse()
        ->and($config->trackingEndpoint())->toBe(TestCase::TRACKING)
        ->and($config->endpoint())->toBe(TestCase::PRODUCTION);
});
