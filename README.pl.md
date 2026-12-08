# Laravel Poczta Polska

[![tests](https://github.com/beziworld/laravel-poczta-polska/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-poczta-polska/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-poczta-polska.svg)](https://packagist.org/packages/beziworld/laravel-poczta-polska)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-poczta-polska.svg)](LICENSE.md)

Klient [Poczty Polskiej](https://www.poczta-polska.pl/) dla Laravela:

- nadawanie przesyłek przez WebAPI **e-Nadawca** (Elektroniczny Nadawca): bufor, etykiety i wysyłka zbioru
- typowane klasy dla Pocztex 2.0 Kurier, Pocztex 2.0 Na Dziś, Pocztex Kurier 48, Paczki Pocztowej i listu poleconego,
  z pobraniem, ubezpieczeniem, wartością deklarowaną, wielopaczkowością i odbiorem w punkcie (placówki, punkty
  partnerskie, Automaty Pocztex)
- etykiety (PDF lub ZPL), książka nadawcza, status i zawartość zbioru, urzędy nadania, karty umowy, bufory
- placówki pocztowe, punkty i automaty (`getPlacowkiPocztowe`)
- **śledzenie przesyłek** przez publiczny web service „Śledzenie przesyłek” (WS-Security), pojedynczo i zbiorczo,
  z typowanymi zdarzeniami oraz pomocnikami „doręczona” i „czeka na odbiór”
- wiele kont (nazwane połączenia i dane logowania podawane w locie)
- SOAP przez klienta HTTP Laravela: bez `ext-soap`, wszystko do zamockowania przez `Http::fake()`

[English documentation](README.md)

### Po co kolejna paczka?

Istniejące paczki PHP to wygenerowane z WSDL klasy e-Nadawcy wymagające `ext-soap` (`printu/elektroniczny-nadawca`,
`bitbag/pp-client`) albo klienty samego śledzenia. Ta paczka obejmuje oba serwisy w Laravelu: typowane klasy
przesyłek i DTO, wiele kont, wsparcie `Http::fake()` i brak zależności od `ext-soap`.

## Instalacja

```bash
composer require beziworld/laravel-poczta-polska
php artisan vendor:publish --tag=poczta-polska-config   # opcjonalnie
```

```dotenv
POCZTA_POLSKA_USERNAME=...            # login i hasło e-Nadawcy (HTTP Basic)
POCZTA_POLSKA_PASSWORD=...
POCZTA_POLSKA_SANDBOX=false           # true = środowisko integracyjne int-e-nadawca.api.poczta-polska.pl (osobne konto)
POCZTA_POLSKA_POSTING_OFFICE=260578   # domyślny urząd nadania dla sendEnvelope, zob. postingOffices()
POCZTA_POLSKA_LABEL_FORMAT=PDF_FORMAT # albo ZPL_FORMAT

POCZTA_POLSKA_TRACKING_USERNAME=      # puste = publiczne konto sledzeniepp / PPSA (do testów, 1 przesyłka na zapytanie)
POCZTA_POLSKA_TRACKING_PASSWORD=
POCZTA_POLSKA_TRACKING_LANGUAGE=pl    # nazwy zdarzeń po polsku (pl) lub angielsku (en)
```

Dane e-Nadawcy są potrzebne tylko do nadawania; samo śledzenie działa bez nich.

## Nadawanie: bufor i zbiór

e-Nadawca zbiera przesyłki w buforze. Dodaj przesyłki, pobierz etykiety i przekaż bufor jako zbiór **tego samego dnia**,
w którym dodano pierwszą przesyłkę.

```php
use Beziworld\PocztaPolska\Data\Address;
use Beziworld\PocztaPolska\Data\CashOnDelivery;
use Beziworld\PocztaPolska\Data\Insurance;
use Beziworld\PocztaPolska\Data\PocztexCourier;
use Beziworld\PocztaPolska\Enums\PocztexFormat;
use Beziworld\PocztaPolska\Facades\PocztaPolska;

PocztaPolska::clearEnvelope();   // zalecane przed pierwszą przesyłką w sesji

$added = PocztaPolska::addShipment(new PocztexCourier(
    receiver: new Address('Anna Kowalska', 'Długa', '5', 'Kraków', '30-001', apartmentNumber: '3',
        email: 'anna@example.com', mobile: '600700800'),
    weight: 2500,                                    // gramy
    format: PocztexFormat::M,
    cashOnDelivery: new CashOnDelivery(149.99, '25101000000000000000000000', 'Zamówienie 1001'),   // zł
    insurance: new Insurance(1000),                  // poziom z insuranceLevels()
    contents: 'Książki',
    reference: 'ORDER-1001',
));

$added->trackingNumber;   // PX6000279796
$added->guid;             // wygenerowany 32-znakowy GUID (albo podany przez Ciebie)

$pdf = PocztaPolska::labels($added->guid);           // etykieta adresowa

$envelope = PocztaPolska::sendEnvelope();            // skonfigurowany urząd nadania albo sendEnvelope(260578)
PocztaPolska::envelopeStatus($envelope->id);         // EnvelopeStatus::Sent, Accepted, ...
PocztaPolska::envelopeContents($envelope->id);       // list<EnvelopeShipment>
PocztaPolska::outboxBook($envelope->id);             // książka nadawcza w PDF
```

Pozostałe produkty: `PocztexToday` (Pocztex 2.0 Na Dziś), `BusinessParcel` (Pocztex Kurier 48), `PostalParcel`
(Paczka Pocztowa), `RegisteredLetter` (przesyłka polecona). Kolejne paczki przesyłki wielopaczkowej Pocztex podaje się
w `additionalParcels: [new PocztexParcel(1200)]`.

`addShipments([...])` wysyła do 500 przesyłek naraz i zwraca `AddedShipment` dla każdej z nich; odrzucone mają
wypełnione `errors` zamiast wyjątku. `removeShipments($guids)` usuwa przesyłki z bufora, a `buffers()` i
`createBuffer()` obsługują wiele buforów.

## Odbiór w punkcie

```php
use Beziworld\PocztaPolska\Enums\Voivodeship;

$points = PocztaPolska::points(Voivodeship::Mazowieckie, pickupPointsOnly: true);   // odświeżaj raz na dobę
$points[0]->id;            // PNI, np. 536966
$points[0]->isLocker();    // Automat Pocztex
$points[0]->maxCashOnDelivery;

new PocztexCourier(receiver: $address, weight: 1000, format: PocztexFormat::S, pickupPoint: 536966);
```

Automaty przyjmują tylko część formatów i kwot pobrania, bez usług „ostrożnie” i „sprawdzenie zawartości”;
e-Nadawca zgłasza to jako błędy. `postingPoint:` lub `channel: ShipmentChannel::ParcelLocker` pozwalają nadać
przesyłkę w placówce lub automacie zamiast odbioru przez kuriera. `pointsByPni([...])` pobiera punkty po PNI.

## Etykiety i dokumenty

```php
use Beziworld\PocztaPolska\Enums\PrintFormat;
use Beziworld\PocztaPolska\Enums\PrintKind;

PocztaPolska::labels([$guid1, $guid2]);                              // jeden plik
PocztaPolska::prints([$guid1, $guid2], separateFiles: true);         // list<Label> z guid i treścią
PocztaPolska::prints([$guid], PrintKind::CashOnDeliveryForm);        // blankiet pobrania, deklaracja celna, ...
PocztaPolska::labels($guid, PrintFormat::Zpl);
```

## Śledzenie

```php
$shipment = PocztaPolska::tracking()->track('PX6000279796');

$shipment->found();             // false dla nieznanych (tylko przesyłki ze zdarzeniem z ostatnich 30 dni)
$shipment->isDelivered();
$shipment->isAwaitingPickup();  // czeka w placówce, punkcie lub automacie
$shipment->state();             // TrackingState::InTransit, ...

foreach ($shipment->events as $event) {
    $event->code;          // P_NAD, P_D, P_KWD, ... (mapuj kody, nie nazwy)
    $event->name;
    $event->occurredAt;
    $event->unit;
}

PocztaPolska::tracking()->trackMany(['PX1', 'PX2']);                 // więcej niż 1 wymaga własnego konta
PocztaPolska::tracking()->trackMany(['PX1'], now()->subWeek(), now());
PocztaPolska::tracking()->maxShipments();
```

Publiczne dane (`sledzeniepp` / `PPSA`) Poczta Polska udostępnia do jednorazowych zapytań i testów. Do ruchu
produkcyjnego zamów dedykowane konto.

## Śledzenie statusów

Poczta Polska nie wysyła webhooków ze statusami, więc `poczta-polska:track` odpytuje usługę śledzenia i wysyła event
`ShipmentStatusChanged`, gdy ostatnie zdarzenie przesyłki ma nowy kod (pierwsze sprawdzenie numeru też wysyła event).
Ostatnio widziany kod jest trzymany w cache (`POCZTA_POLSKA_TRACKING_CACHE_STORE`, `POCZTA_POLSKA_TRACKING_TTL`
w sekundach, domyślnie 30 dni). Błąd jednego numeru jest raportowany, a pozostałe są sprawdzane dalej; komenda kończy
się wtedy kodem błędu. `--connection` wybiera dane śledzenia skonfigurowanego połączenia.

```bash
php artisan poczta-polska:track PX6000279796 PX6000279797
```

Bez argumentów komenda śledzi numery zwrócone przez resolver ustawiony w `poczta-polska.tracking.resolver` (klasa
wywoływalna rozwiązywana z kontenera):

```php
// config/poczta-polska.php: 'tracking' => [..., 'resolver' => App\Shipping\UndeliveredPocztaShipments::class],
final class UndeliveredPocztaShipments
{
    public function __invoke(): iterable
    {
        return Order::query()->whereNotNull('pp_tracking_number')->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))->pluck('pp_tracking_number');
    }
}

// routes/console.php
Schedule::command('poczta-polska:track')->everyThirtyMinutes()->withoutOverlapping();
```

Publiczne konto śledzenia sprawdza jedną przesyłkę na zapytanie; przy wielu przesyłkach poproś o dedykowane konto.

## Testy w aplikacji

`PocztaPolska::fake()` odpowiada na wywołania e-Nadawcy i śledzenia przygotowanymi kopertami SOAP dobranymi według
operacji, na każdym endpoincie każdego skonfigurowanego połączenia, więc w testach działają prawdziwi klienci i obiekty
danych, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do Poczty Polskiej.

```php
use Beziworld\PocztaPolska\Facades\PocztaPolska;

PocztaPolska::fake();   // addShipment PX6000279796, etykieta PDF, zbiór 987654, doręczenie w śledzeniu
PocztaPolska::fake(['sprawdzPrzesylkePl' => '<ax21:numer>PX1</ax21:numer><ax21:status>-1</ax21:status>']);   // nadpisanie

PocztaPolska::assertShipmentCreated(fn (string $soapBody) => str_contains($soapBody, 'Kowalski'));
PocztaPolska::assertLabelRequested($guid);
PocztaPolska::assertEnvelopeSent();
PocztaPolska::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx śledzenia oraz operacji e-Nadawcy tylko do odczytu (wydruki, status
  i zawartość zbioru, urzędy, placówki, karty, GUID) są ponawiane z rosnącym opóźnieniem
  (`POCZTA_POLSKA_RETRY_ATTEMPTS=3`, `POCZTA_POLSKA_RETRY_SLEEP=200` ms, `1` wyłącza; `retry` można nadpisać
  w połączeniu). Błędy SOAP (Fault) są odpowiedzią usługi i nie są ponawiane. Operacje zmieniające dane
  (`addShipment`, `sendEnvelope`, `clearEnvelope`, `createEnvelopeBufor`, ...) nigdy nie są ponawiane.
- **Logi:** `POCZTA_POLSKA_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania każdego połączenia. Treść SOAP, nagłówki i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan poczta-polska:ping [--connection=warehouse]` weryfikuje dane e-Nadawcy
  operacją `hello`, tylko do odczytu.
- **About:** `php artisan about` pokazuje domyślne połączenie, liczbę połączeń, środowisko, obecność danych e-Nadawcy,
  konto śledzenia (publiczne lub własne), resolver śledzenia i kanał logów.

## Wiele kont

```php
// config/poczta-polska.php
'connections' => [
    'default' => [],
    'warehouse' => [
        'username' => env('POCZTA_POLSKA_WAREHOUSE_USERNAME'),
        'password' => env('POCZTA_POLSKA_WAREHOUSE_PASSWORD'),
        'posting_office' => 123456,
    ],
],
```

```php
PocztaPolska::connection('warehouse')->addShipment($shipment);
PocztaPolska::tracking('warehouse')->track('PX1');

$client = PocztaPolska::using(['username' => $tenant->login, 'password' => $tenant->password]);   // dane w locie
```

Opcje poza `connections` są wspólne dla wszystkich połączeń. `ENadawcaClient` i `TrackingClient` można też
wstrzykiwać; korzystają z domyślnego połączenia.

## Błędy

| Wyjątek | Kiedy |
|---|---|
| `ApiException` | e-Nadawca zwrócił błędy lub SOAP fault: `errorNumber()` (np. 40102 produkt spoza umowy), `apiErrors()` z `number`, `description`, `guid`, `httpStatus()` |
| `TrackingException` | serwis śledzenia odrzucił zapytanie zbiorcze (`errorNumber()` -1 za dużo przesyłek, -2 brak uprawnień, -3 błędne daty) lub zwrócił fault |
| `AuthenticationFailed` | błędne dane logowania (HTTP 401 z e-Nadawcy, błąd WS-Security ze śledzenia) |
| `ConnectionFailed` | brak połączenia z serwisem |
| `InvalidConfiguration` | brak danych logowania lub nieznane połączenie |

Wszystkie dziedziczą po `PocztaPolskaException`. Zapytania nigdy nie są ponawiane automatycznie: po przekroczeniu
czasu `addShipment` lub `sendEnvelope` sprawdź bufor (`call('getEnvelopeBufor')`) lub listę zbiorów przed ponowną
wysyłką. Każda inna operacja jest dostępna przez `call($operation, $parameters)`.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Autor

Stworzone i utrzymywane przez **Kamila Ćwiertnię**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia: [GitHub issues](https://github.com/beziworld/laravel-poczta-polska/issues)

Potrzebujesz integracji wysyłek w swoim sklepie? Skontaktuj się przez [beziworld.eu](https://beziworld.eu).

### Inne paczki autora

[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel) ·
[laravel-orlen-paczka](https://github.com/beziworld/laravel-orlen-paczka) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka) ·
[laravel-apaczka](https://github.com/beziworld/laravel-apaczka)

## Licencja

MIT. Zobacz [LICENSE.md](LICENSE.md). Paczka nie jest powiązana z Pocztą Polską S.A.
