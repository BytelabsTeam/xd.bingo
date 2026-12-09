<?php

namespace App\Http\Middleware;

use App\Services\MiniApp\MiniAppTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMiniApp
{
    public function __construct(
        private readonly MiniAppTokenService $tokens,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Local dev: trust X-Dev-Telegram-User-Id before token validation so a stale
        // sessionStorage token (e.g. after a server restart) does not block requests.
        if (config('app.debug')) {
            $devUserId = trim((string) $request->header('X-Dev-Bale-User-Id', $request->header('X-Dev-Telegram-User-Id', '')));
            if ($devUserId !== '') {
                $request->attributes->set('external_user_id', $devUserId);

                return $next($request);
            }
        }

        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            return response()->json([
                'success' => false,
                'message' => 'لطفاً دوباره وارد شوید.',
            ], 401);
        }

        $externalUserId = $this->tokens->resolve($token);

        if ($externalUserId === null) {
            return response()->json([
                'success' => false,
                'message' => 'نشست شما منقضی شده. لطفاً مینی‌اپ را ببندید و دوباره باز کنید.',
            ], 401);
        }

        $request->attributes->set('external_user_id', $externalUserId);

        return $next($request);
    }
}
