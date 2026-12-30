<?php

namespace Ciplnew\BugTracking;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\ServiceProvider;
use Throwable;

class BugTrackServiceProvider extends ServiceProvider
{
    public const VERSION = BugTrack::VERSION;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/bugtracking.php', 'bugtracking');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/bugtracking.php' => config_path('bugtracking.php'),
            ], 'bugtracking-config');
        }

        $options = array_filter([
            'enabled' => config('bugtracking.enabled'),
            'dsn' => config('bugtracking.dsn'),
            'url' => config('bugtracking.url'),
            'key' => config('bugtracking.key'),
            'environment' => config('bugtracking.environment'),
            'ignore_exceptions' => config('bugtracking.ignore', []),
            'capture_http_status' => config('bugtracking.capture_http_status', true),
            'connect_timeout_ms' => config('bugtracking.connect_timeout_ms'),
            'timeout_ms' => config('bugtracking.timeout_ms'),
            'traces_sample_rate' => config('bugtracking.traces_sample_rate'),
            'traces_allow_blocking_send' => config('bugtracking.traces_allow_blocking_send'),
            'project_root' => function_exists('base_path') ? base_path() : null,
            'framework' => 'laravel',
            'sdk_name' => 'bugtrack-laravel',
        ], static fn ($value) => $value !== null && $value !== '');

        BugTrack::init($options);
        BugTrack::client()?->setFramework('laravel', [
            'laravel' => method_exists($this->app, 'version') ? (string) $this->app->version() : '',
        ]);

        $this->app->afterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            if (! method_exists($handler, 'reportable')) {
                return;
            }

            $handler->reportable(function (Throwable $e) {
                BugTrack::captureException($e);
            });
        });

        if (! $this->app->runningInConsole()) {
            $this->app->booted(function () {
                try {
                    $this->bindRequestContext();
                    $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
                    if (method_exists($kernel, 'pushMiddleware')) {
                        $kernel->pushMiddleware(BugTrackStatusMiddleware::class);
                    }
                } catch (Throwable $ignored) {
                    // Status responses are optional when the HTTP kernel is unavailable.
                }
            });
        }
    }

    private function bindRequestContext(): void
    {
        if (! function_exists('request')) {
            return;
        }

        try {
            $request = request();
            $route = $request->route();
            if ($route && method_exists($route, 'uri')) {
                BugTrack::setTransaction(strtoupper($request->method()).' /'.ltrim((string) $route->uri(), '/'));
            }
            if (function_exists('auth') && auth()->hasUser()) {
                $user = auth()->user();
                BugTrack::setUser([
                    'id' => (string) $user->getAuthIdentifier(),
                    'email' => $user->email ?? null,
                ]);
            }
        } catch (Throwable $ignored) {
        }
    }
}
