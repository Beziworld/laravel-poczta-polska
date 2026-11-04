<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

use Beziworld\PocztaPolska\Enums\TrackingState;
use Beziworld\PocztaPolska\Enums\TrackingStatus;
use Beziworld\PocztaPolska\Support\Soap;
use Carbon\CarbonImmutable;

/**
 * Tracking result for one shipment number (Przesylka with DanePrzesylki).
 *
 * Only shipments with at least one event in the last 30 days are known to
 * the service. Events are ordered as returned, oldest first.
 */
final readonly class TrackedShipment
{
    /**
     * @param list<TrackingEvent> $events
     * @param list<string> $relatedNumbers
     */
    public function __construct(
        public string $number,
        public TrackingStatus $status,
        public ?string $serviceCode = null,
        public ?string $serviceName = null,
        public ?CarbonImmutable $postedOn = null,
        public ?string $originCountry = null,
        public ?string $destinationCountry = null,
        public ?float $weight = null,
        public ?string $format = null,
        public ?string $postingOffice = null,
        public ?string $destinationOffice = null,
        public bool $finished = false,
        public array $events = [],
        public array $relatedNumbers = [],
    ) {}

    /**
     * @param array<array-key, mixed> $node
     */
    public static function fromSoap(array $node): self
    {
        $data = is_array($node['danePrzesylki'] ?? null) ? $node['danePrzesylki'] : [];
        $procedure = is_array($data['proceduraSerwis'] ?? null) ? $data['proceduraSerwis'] : [];
        $postedOn = Soap::string($data, 'dataNadania');
        $related = [];

        foreach (Soap::items($procedure['przesylkiPowiazane'] ?? null, 'przesylkaPowiazana') as $item) {
            $number = Soap::string($item, 'nrPrzesylkiPowiazanej');

            if ($number !== null) {
                $related[] = $number;
            }
        }

        return new self(
            number: Soap::string($node, 'numer') ?? Soap::string($data, 'numer') ?? '',
            status: TrackingStatus::fromCode(Soap::int($node, 'status')),
            serviceCode: Soap::string($data, 'kodRodzPrzes'),
            serviceName: Soap::string($data, 'rodzPrzes'),
            postedOn: $postedOn !== null ? CarbonImmutable::parse($postedOn, 'Europe/Warsaw')->startOfDay() : null,
            originCountry: Soap::string($data, 'kodKrajuNadania'),
            destinationCountry: Soap::string($data, 'kodKrajuPrzezn'),
            weight: Soap::float($data, 'masa'),
            format: Soap::string($data, 'format'),
            postingOffice: is_array($data['urzadNadania'] ?? null) ? Soap::string($data['urzadNadania'], 'nazwa') : null,
            destinationOffice: is_array($data['urzadPrzezn'] ?? null) ? Soap::string($data['urzadPrzezn'], 'nazwa') : null,
            finished: Soap::bool($data, 'zakonczonoObsluge') ?? false,
            events: array_map(TrackingEvent::fromSoap(...), Soap::items($data['zdarzenia'] ?? null, 'zdarzenie')),
            relatedNumbers: $related,
        );
    }

    /**
     * Whether the service knows the shipment and returned its details.
     */
    public function found(): bool
    {
        return $this->status->hasData();
    }

    public function lastEvent(): ?TrackingEvent
    {
        return $this->events !== [] ? $this->events[array_key_last($this->events)] : null;
    }

    /**
     * Current state, derived from the latest event with a known code.
     */
    public function state(): ?TrackingState
    {
        foreach (array_reverse($this->events) as $event) {
            $state = $event->state();

            if ($state !== null) {
                return $state;
            }
        }

        return null;
    }

    /**
     * Whether the shipment was delivered or collected by the recipient.
     */
    public function isDelivered(): bool
    {
        return $this->state()?->isDelivered() ?? false;
    }

    /**
     * Whether the shipment waits for collection at a post office, a point or a locker.
     */
    public function isAwaitingPickup(): bool
    {
        return $this->state()?->isAwaitingPickup() ?? false;
    }
}
