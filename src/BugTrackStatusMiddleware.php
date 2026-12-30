<?php

namespace Ciplnew\BugTracking;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports HTTP error responses that were returned without an exception,
 * such as a controller that responds with status 403 or 500.
 */
class BugTrackStatusMiddleware
{
    public const REPORTED_ATTRIBUTE = 'bugtrack_exception_reported';

    public function handle(Request $request, Closure $next): mixed
    {
        // Normally already started in BugTrack::init(); this covers long-lived workers,
        // where init() runs once and each later request needs its own transaction.
        try {
            BugTrack::client()?->startTransaction();
        } catch (\Throwable $ignored) {
        }

        $response = $next($request);

        if ($response instanceof Response) {
            $status = $response->getStatusCode();
            if ($status >= 400 && $status <= 599 && ! $request->attributes->get(self::REPORTED_ATTRIBUTE)) {
                BugTrack::captureHttpStatus($status);
                $request->attributes->set(self::REPORTED_ATTRIBUTE, true);
            }
        }

        return $response;
    }

    /**
     * Laravel calls this after the response has been sent to the browser, so sending
     * the performance transaction here does not add to the response time.
     */
    public function terminate(mixed $request, mixed $response): void
    {
        try {
            $client = BugTrack::client();
            if ($client === null || $client->activeTransaction() === null) {
                return;
            }

            $name = null;
            if ($request instanceof Request) {
                $route = $request->route();
                if (is_object($route) && method_exists($route, 'uri')) {
                    $name = strtoupper($request->method()).' /'.ltrim((string) $route->uri(), '/');
                }
            }
            $status = $response instanceof Response ? $response->getStatusCode() : null;

            $client->finishTransaction($status, null, $name);
        } catch (\Throwable $ignored) {
        }
    }
}
