<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reporting toggle
    |--------------------------------------------------------------------------
    |
    | When disabled, exceptions are still handled by Laravel but never sent
    | to the Go BugTrack API.
    |
    */

    'enabled' => env('BUGTRACK_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Ingest connection
    |--------------------------------------------------------------------------
    |
    | Preferred: a DSN from the BugTrack project page, for example
    | http://<project-key>@127.0.0.1:8080/<project-id>
    |
    | Or set URL + key separately. BUG_TRCAK_KEY is kept as a fallback for
    | existing .env files from the Python-era package.
    |
    */

    'dsn' => env('BUGTRACK_DSN'),

    'url' => env('BUGTRACK_URL'),

    'key' => env('BUGTRACK_KEY', env('BUG_TRCAK_KEY')),

    'environment' => env('BUGTRACK_ENVIRONMENT', env('APP_ENV', 'production')),

    /*
    |--------------------------------------------------------------------------
    | Ignored exceptions
    |--------------------------------------------------------------------------
    |
    | Extra exception classes to skip. HTTP error responses, including 4xx
    | statuses such as 403, are reported with their service code.
    |
    */

    'ignore' => [],

    /*
    |--------------------------------------------------------------------------
    | HTTP status capture
    |--------------------------------------------------------------------------
    |
    | When true, BugTrack reports HTTP 4xx/5xx responses and includes
    | response.status on exception events. Status-only responses such as a
    | controller returning 403 without throwing are also reported.
    |
    */

    'capture_http_status' => env('BUGTRACK_CAPTURE_HTTP_STATUS', true),

    'connect_timeout_ms' => env('BUGTRACK_CONNECT_TIMEOUT_MS', 2000),

    'timeout_ms' => env('BUGTRACK_TIMEOUT_MS', 3000),

    /*
    |--------------------------------------------------------------------------
    | Performance tracing
    |--------------------------------------------------------------------------
    |
    | Share of web requests timed and sent as performance transactions, from
    | 0 (off, the default) to 1 (every request). The transaction is sent after
    | the response has gone out. Use about 0.2 on busy apps and 1.0 on
    | low-traffic ones.
    |
    */

    'traces_sample_rate' => env('BUGTRACK_TRACES_SAMPLE_RATE', 0),

    // Servers without fastcgi_finish_request (Apache mod_php) cannot release the
    // response before the send, so tracing stays off there unless this is true.
    'traces_allow_blocking_send' => env('BUGTRACK_TRACES_ALLOW_BLOCKING_SEND', false),

];
