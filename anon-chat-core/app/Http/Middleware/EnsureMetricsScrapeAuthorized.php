<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMetricsScrapeAuthorized
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('monitoring.metrics_token');

        if ($token !== null && $token !== '') {
            $auth = $request->bearerToken() ?? $request->header('X-Metrics-Token');

            if ($auth !== $token) {
                abort(403, 'Invalid metrics token.');
            }
        }

        return $next($request);
    }
}
