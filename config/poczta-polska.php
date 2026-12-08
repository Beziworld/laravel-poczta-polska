<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | Connection used by the facade and by injected clients. Define more
    | accounts under "connections"; their options override the shared ones
    | below.
    |
    */

    'default' => env('POCZTA_POLSKA_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | e-Nadawca credentials
    |--------------------------------------------------------------------------
    |
    | Login and password of the Elektroniczny Nadawca account. The sandbox
    | uses the integration environment (int-e-nadawca.api.poczta-polska.pl),
    | which has its own accounts. The posting office (urzadNadania) is the
    | default for sendEnvelope; list the allowed ones with postingOffices().
    |
    */

    'username' => env('POCZTA_POLSKA_USERNAME'),

    'password' => env('POCZTA_POLSKA_PASSWORD'),

    'sandbox' => (bool) env('POCZTA_POLSKA_SANDBOX', false),

    'posting_office' => env('POCZTA_POLSKA_POSTING_OFFICE'),

    'timeout' => (int) env('POCZTA_POLSKA_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Labels
    |--------------------------------------------------------------------------
    |
    | Format: PDF_FORMAT or ZPL_FORMAT. Resolution (ZPL only): DPI_203 or
    | DPI_300.
    |
    */

    'label' => [
        'format' => env('POCZTA_POLSKA_LABEL_FORMAT', 'PDF_FORMAT'),
        'resolution' => env('POCZTA_POLSKA_LABEL_RESOLUTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracking
    |--------------------------------------------------------------------------
    |
    | Credentials of the "Śledzenie przesyłek" web service. When empty, the
    | public account published by Poczta Polska (sledzeniepp / PPSA) is
    | used: it is meant for development and one-off queries and checks one
    | shipment per request. Request a dedicated account for production.
    | Language "pl" returns Polish event names, "en" English ones.
    |
    | The "poczta-polska:track" command dispatches ShipmentStatusChanged when
    | the latest event of a shipment changes. Without arguments it tracks the
    | numbers returned by the resolver: an invokable class, resolved from the
    | container, returning an iterable of numbers (e.g. of undelivered
    | orders). The last seen status is kept in the cache store for "ttl"
    | seconds. These three options are shared by every connection.
    |
    */

    'tracking' => [
        'username' => env('POCZTA_POLSKA_TRACKING_USERNAME'),
        'password' => env('POCZTA_POLSKA_TRACKING_PASSWORD'),
        'language' => env('POCZTA_POLSKA_TRACKING_LANGUAGE', 'pl'),
        'resolver' => null,
        'cache_store' => env('POCZTA_POLSKA_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('POCZTA_POLSKA_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only operations
    | (tracking, prints, envelope status and contents, offices, points,
    | cards, GUIDs) are retried with an exponential delay (attempts is the
    | total number of tries, 1 disables retrying). SOAP faults are answers of
    | the service and are not repeated. Operations that change data
    | (addShipment, sendEnvelope, clearEnvelope, createEnvelopeBufor, ...) are
    | never retried, because e-Nadawca offers no idempotency key for them.
    | Both options can be overridden per connection.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request of every connection. Bodies, headers and credentials are
    | never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('POCZTA_POLSKA_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('POCZTA_POLSKA_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('POCZTA_POLSKA_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Additional accounts, for example one per company or warehouse:
    |
    | 'warehouse' => [
    |     'username' => env('POCZTA_POLSKA_WAREHOUSE_USERNAME'),
    |     'password' => env('POCZTA_POLSKA_WAREHOUSE_PASSWORD'),
    |     'posting_office' => 260578,
    | ],
    |
    */

    'connections' => [
        'default' => [],
    ],

];
