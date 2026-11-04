<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Poczta Polska manager and the clients of the default connection.
 */
final class PocztaPolskaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/poczta-polska.php', 'poczta-polska');

        $this->app->singleton(PocztaPolskaManager::class, static fn(Application $app): PocztaPolskaManager => new PocztaPolskaManager(
            $app->make(HttpFactory::class),
            $app->make(Config::class),
        ));

        $this->app->bind(ENadawcaClient::class, static fn(Application $app): ENadawcaClient => $app->make(PocztaPolskaManager::class)->connection());
        $this->app->bind(TrackingClient::class, static fn(Application $app): TrackingClient => $app->make(PocztaPolskaManager::class)->tracking());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/poczta-polska.php' => $this->app->configPath('poczta-polska.php')], 'poczta-polska-config');
        }
    }
}
