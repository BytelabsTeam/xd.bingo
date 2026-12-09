<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrustArvanRealIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $arRealIp = $request->header('ar-real-ip');

        if (is_string($arRealIp) && filter_var($arRealIp, FILTER_VALIDATE_IP)) {
            $request->server->set('REMOTE_ADDR', $arRealIp);
            $request->headers->set('X-Forwarded-For', $arRealIp);
        }

        return $next($request);
    }
}
