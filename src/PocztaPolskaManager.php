<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Beziworld\PocztaPolska\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves Poczta Polska clients for any number of accounts.
 *
 * Named connections (each with its own e-Nadawca login, posting office and
 * tracking credentials) are defined in config/poczta-polska.php, in the
 * same way as database connections; options outside "connections" are
 * shared defaults. Clients for credentials stored at runtime (for example
 * per tenant in the database) are created with using(). Calls made
 * directly on the manager go to the default connection.
 *
 * @mixin ENadawcaClient
 */
final class PocztaPolskaManager
{
    /** @var array<string, ENadawcaClient> */
    private array $clients = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * e-Nadawca client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined.
     */
    public function connection(?string $name = null): ENadawcaClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= new ENadawcaClient($this->http, $this->configFor($name), $name, $this->logger);
    }

    /**
     * Tracking client of a configured connection; the default connection when no name is given.
     */
    public function tracking(?string $connection = null): TrackingClient
    {
        return $this->connection($connection)->tracking();
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param PocztaPolskaConfig|array<string, mixed> $config Keys as in a connection: username, password, sandbox, posting_office, tracking, ...
     */
    public function using(PocztaPolskaConfig|array $config): ENadawcaClient
    {
        return new ENadawcaClient(
            $this->http,
            $config instanceof PocztaPolskaConfig ? $config : PocztaPolskaConfig::fromArray(self::merge($this->shared(), $config)),
            logger: $this->logger,
        );
    }

    public function getDefaultConnection(): string
    {
        $default = $this->config->get('poczta-polska.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('poczta-polska.connections');

        if (! is_array($connections) || $connections === []) {
            return [$this->getDefaultConnection()];
        }

        return array_map(strval(...), array_keys($connections));
    }

    /**
     * Forgets resolved clients, for example after the configuration changed.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];

            return;
        }

        unset($this->clients[$name]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $callable = [$this->connection(), $method];

        if (! is_callable($callable)) {
            throw new \BadMethodCallException(sprintf('Method %s::%s does not exist.', ENadawcaClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function configFor(string $name): PocztaPolskaConfig
    {
        $connections = $this->config->get('poczta-polska.connections');

        if (! is_array($connections) || $connections === []) {
            if ($name !== $this->getDefaultConnection()) {
                throw InvalidConfiguration::unknownConnection($name);
            }

            return PocztaPolskaConfig::fromArray($this->shared());
        }

        $connection = $connections[$name] ?? null;

        if (! is_array($connection)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return PocztaPolskaConfig::fromArray(self::merge($this->shared(), $connection));
    }

    /**
     * Applies connection options over the shared ones; empty values (unset environment variables) do not override.
     *
     * @param array<string, mixed> $shared
     * @param array<array-key, mixed> $connection
     * @return array<string, mixed>
     */
    private static function merge(array $shared, array $connection): array
    {
        foreach ($connection as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $key = (string) $key;
            $shared[$key] = is_array($value) && is_array($shared[$key] ?? null) ? self::merge($shared[$key], $value) : $value;
        }

        return $shared;
    }

    /**
     * Options shared by every connection: everything outside "default" and "connections".
     *
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        $config = $this->config->get('poczta-polska', []);
        $config = is_array($config) ? $config : [];
        unset($config['default'], $config['connections']);

        /** @var array<string, mixed> $config */
        return $config;
    }
}
