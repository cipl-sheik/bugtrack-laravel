# BugTrack PHP package

One Composer package for **Laravel, Core PHP, Symfony, CodeIgniter 3, and CodeIgniter 4**.

```bash
composer require ciplnew/bugtracking
```

It reports exceptions, fatals, warnings, and HTTP 4xx/5xx responses to the BugTrack ingest API (`POST /api/v1/ingest`). Every error event includes `response.status` when the HTTP code is known, for example `403` or `500`. Status-only responses without an exception are reported as `HTTP 403`, `HTTP 404`, `HTTP 500`, and so on.

This package does **not** require Laravel. Laravel apps get auto-discovery. Core PHP, Symfony, and CodeIgniter call `BugTrack::init()`.

## Requirements

- PHP 8.1+
- `ext-curl` and `ext-json`
- A BugTrack / AppRadar project API key

## Configure

```env
BUGTRACK_ENABLED=true
BUGTRACK_URL=https://appradar.colanapps.in/api/v1/ingest
BUGTRACK_KEY=YOUR_PROJECT_KEY
BUGTRACK_ENVIRONMENT=production
```

DSN form: `BUGTRACK_DSN=https://YOUR_PROJECT_KEY@appradar.colanapps.in/1`

`BUG_TRCAK_KEY` is still read if `BUGTRACK_KEY` is empty.

## Laravel

Leave package auto-discovery enabled. `BugTrackServiceProvider` registers automatically.

Optional:

```bash
php artisan vendor:publish --tag=bugtracking-config
```

Do not add `BugTrackController::bugTrack($e)` in `Handler.php` unless you are maintaining a legacy install.

## Core PHP

Call `init()` once from a file every page already includes:

```php
require __DIR__ . '/vendor/autoload.php';

\Ciplnew\BugTracking\BugTrack::init([
    'url' => getenv('BUGTRACK_URL'),
    'key' => getenv('BUGTRACK_KEY'),
    'environment' => getenv('BUGTRACK_ENVIRONMENT') ?: 'production',
    'project_root' => __DIR__,
]);
```

The old class name `\Ciplnew\BugTrackingPhp\BugTrack` still works as an alias.

## Symfony

```php
require __DIR__ . '/../vendor/autoload.php';

\Ciplnew\BugTracking\BugTrack::init();

$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'prod', (bool) ($_SERVER['APP_DEBUG'] ?? false));
\Ciplnew\BugTracking\BugTrack::bindSymfony($kernel);
```

## CodeIgniter 4

Call `BugTrack::init()` from `public/index.php` after Composer autoload.

## CodeIgniter 3

Call `BugTrack::init()` from `index.php` after Composer autoload.

## Manual capture

```php
try {
    risky();
} catch (\Throwable $e) {
    \Ciplnew\BugTracking\BugTrack::captureException($e);
    throw $e;
}

\Ciplnew\BugTracking\BugTrack::setUser(['id' => $userId, 'email' => $email]);
\Ciplnew\BugTracking\BugTrack::setTag('queue', 'billing');
\Ciplnew\BugTracking\BugTrack::addBreadcrumb('app', 'checkout started');
```

## Performance

The SDK can time each web request and send it as a performance transaction (name, duration, HTTP method and status) to `/api/v1/performance/transactions` on the same host and with the same key as error reports. It is off by default.

```env
BUGTRACK_TRACES_SAMPLE_RATE=0.2
```

The value is the share of requests to time, from `0` (off) to `1` (all). Use about `0.2` for busy apps and `1.0` for low-traffic apps. In Core PHP pass `'traces_sample_rate' => 0.2` to `BugTrack::init()`.

- One transaction per request, no spans yet. Laravel names it by route (`GET /orders/{id}`), Symfony by route name, other apps by request path.
- A `5xx` response is recorded as `error`, everything else as `ok`.
- The transaction is sent after the response has gone out: Laravel from a terminable middleware, Symfony on `kernel.terminate`, Core PHP and CodeIgniter from the last shutdown function after `fastcgi_finish_request()`.
- This needs PHP-FPM or LiteSpeed. On servers that cannot release the response early (Apache `mod_php`, `php -S`) nothing is traced unless you set `BUGTRACK_TRACES_ALLOW_BLOCKING_SEND=true`, because there the send keeps the connection open for its duration.
- CLI commands and queue jobs are not timed.

## What is sent

JSON matching the Go ingest contract: `exception`, `stacktrace` with source context, `request`, `response.status` for HTTP 4xx/5xx, `user`, `runtime`, `framework`, `tags`, `breadcrumbs`, `sdk.name=bugtrack` (`bugtrack-laravel` on Laravel).

HTTP codes covered:
- Exception responses such as `401`, `403`, `404`, `419`, `422`, `429`, and `500`
- Status-only responses in `400`–`599`, including a controller that returns `403` without throwing
- Unhandled web exceptions default to `500` when no other status is set
- CLI/cron jobs send HTTP status when `report_http_in_cli` is enabled

The client sends `X-BugTrack-Key`. Reporting is fire-and-forget. Set `BUGTRACK_TRACE=1` to print ingest HTTP status on stderr.
