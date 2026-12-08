<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Beziworld\PocztaPolska\Console\PingCommand;
use Beziworld\PocztaPolska\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the Poczta Polska manager, the clients of the default connection,
 * the console commands and the "about" section.
 */
final class PocztaPolskaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/poczta-polska.php', 'poczta-polska');

        $this->app->singleton(PocztaPolskaManager::class, static function (Application $app): PocztaPolskaManager {
            $config = $app->make(Config::class);
            $channel = $config->get('poczta-polska.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new PocztaPolskaManager(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(ENadawcaClient::class, static fn(Application $app): ENadawcaClient => $app->make(PocztaPolskaManager::class)->connection());
        $this->app->bind(TrackingClient::class, static fn(Application $app): TrackingClient => $app->make(PocztaPolskaManager::class)->tracking());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/poczta-polska.php' => $this->app->configPath('poczta-polska.php')], 'poczta-polska-config');
            $this->commands([PingCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "Poczta Polska" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Poczta Polska', function (): array {
            $config = $this->app->make(Config::class);
            $manager = $this->app->make(PocztaPolskaManager::class);
            $default = $manager->getDefaultConnection();
            $connection = $config->get('poczta-polska.connections.' . $default);
            $connection = is_array($connection) ? $connection : [];
            $value = static fn(string $key): mixed => ($own = data_get($connection, $key)) !== null && $own !== '' ? $own : $config->get('poczta-polska.' . $key);
            $configured = static fn(string $key): bool => is_scalar($item = $value($key)) && trim((string) $item) !== '';

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-poczta-polska')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-poczta-polska')
                    : 'unknown',
                'Default connection' => $default,
                'Connections' => count($manager->connectionNames()),
                'Environment' => filter_var($value('sandbox') ?? false, FILTER_VALIDATE_BOOL) ? 'sandbox' : 'production',
                'e-Nadawca credentials' => $configured('username') && $configured('password')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Tracking account' => $configured('tracking.username') ? 'own' : 'public',
                'Tracking resolver' => is_string($resolver = $config->get('poczta-polska.tracking.resolver')) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('poczta-polska.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
