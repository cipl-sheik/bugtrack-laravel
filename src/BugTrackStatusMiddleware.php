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
}
