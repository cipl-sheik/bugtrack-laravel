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
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        if ($response instanceof Response) {
            $status = $response->getStatusCode();
            if ($status >= 400 && $status <= 599 && ! $request->attributes->get(BugTrackReporter::REPORTED_ATTRIBUTE)) {
                BugTrackReporter::reportStatus($status, $request);
            }
        }

        return $response;
    }
}
