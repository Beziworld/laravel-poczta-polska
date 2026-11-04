<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska;

use Beziworld\PocztaPolska\Enums\PrintFormat;
use Beziworld\PocztaPolska\Enums\PrintResolution;
use Beziworld\PocztaPolska\Exceptions\InvalidConfiguration;

/**
 * Validated, immutable configuration of one Poczta Polska account.
 *
 * e-Nadawca credentials are optional so that an application can use the
 * tracking service alone; they are checked on the first e-Nadawca call.
 * Integration (sandbox) and production accounts are separate.
 */
final readonly class PocztaPolskaConfig
{
    public const string NAMESPACE = 'http://e-nadawca.poczta-polska.pl';

    public const string PRODUCTION_ENDPOINT = 'https://e-nadawca.api.poczta-polska.pl/websrv/';

    public const string SANDBOX_ENDPOINT = 'https://int-e-nadawca.api.poczta-polska.pl/websrv/';

    public const string TRACKING_NAMESPACE = 'http://sledzenie.pocztapolska.pl';

    public const string TRACKING_ENDPOINT = 'https://tt.poczta-polska.pl/Sledzenie/services/Sledzenie';

    /**
     * Public credentials of the tracking service, published by Poczta Polska for one-off queries and development.
     */
    public const string PUBLIC_TRACKING_USERNAME = 'sledzeniepp';

    public const string PUBLIC_TRACKING_PASSWORD = 'PPSA';

    public function __construct(
        public ?string $username = null,
        #[\SensitiveParameter]
        public ?string $password = null,
        public bool $sandbox = false,
        public int $timeout = 60,
        public ?int $postingOffice = null,
        public PrintFormat $labelFormat = PrintFormat::Pdf,
        public ?PrintResolution $labelResolution = null,
        public string $trackingUsername = self::PUBLIC_TRACKING_USERNAME,
        #[\SensitiveParameter]
        public string $trackingPassword = self::PUBLIC_TRACKING_PASSWORD,
        public bool $trackingInPolish = true,
        public ?string $endpoint = null,
        public ?string $trackingEndpoint = null,
    ) {}

    /**
     * @param array<array-key, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $label = is_array($config['label'] ?? null) ? $config['label'] : [];
        $tracking = is_array($config['tracking'] ?? null) ? $config['tracking'] : [];
        $office = $string($config, 'posting_office');
        $format = $string($label, 'format');
        $resolution = $string($label, 'resolution');

        return new self(
            username: $string($config, 'username'),
            password: $string($config, 'password'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 60,
            postingOffice: $office !== null && is_numeric($office) ? (int) $office : null,
            labelFormat: $format !== null ? (PrintFormat::tryFrom(strtoupper($format)) ?? (strtoupper($format) === 'ZPL' ? PrintFormat::Zpl : PrintFormat::Pdf)) : PrintFormat::Pdf,
            labelResolution: $resolution !== null ? PrintResolution::tryFrom(strtoupper($resolution)) : null,
            trackingUsername: $string($tracking, 'username') ?? self::PUBLIC_TRACKING_USERNAME,
            trackingPassword: $string($tracking, 'password') ?? self::PUBLIC_TRACKING_PASSWORD,
            trackingInPolish: strtolower($string($tracking, 'language') ?? 'pl') !== 'en',
            endpoint: $string($config, 'endpoint'),
            trackingEndpoint: $string($tracking, 'endpoint'),
        );
    }

    /**
     * e-Nadawca endpoint of the selected environment.
     */
    public function endpoint(): string
    {
        return $this->endpoint ?? ($this->sandbox ? self::SANDBOX_ENDPOINT : self::PRODUCTION_ENDPOINT);
    }

    public function trackingEndpoint(): string
    {
        return $this->trackingEndpoint ?? self::TRACKING_ENDPOINT;
    }

    /**
     * Whether the tracking client uses the public credentials, which allow one shipment per request.
     */
    public function usesPublicTrackingAccount(): bool
    {
        return $this->trackingUsername === self::PUBLIC_TRACKING_USERNAME;
    }

    /**
     * @return array{0: string, 1: string}
     *
     * @throws InvalidConfiguration When the e-Nadawca username or password is missing.
     */
    public function credentials(): array
    {
        return [
            $this->username ?? throw InvalidConfiguration::missing('username', 'POCZTA_POLSKA_USERNAME'),
            $this->password ?? throw InvalidConfiguration::missing('password', 'POCZTA_POLSKA_PASSWORD'),
        ];
    }
}
