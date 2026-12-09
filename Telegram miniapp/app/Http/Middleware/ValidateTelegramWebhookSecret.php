<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('telegram.webhook_secret');

        if ($expected === null || $expected === '') {
            return $next($request);
        }

        if ($request->header('X-Telegram-Bot-Api-Secret-Token') !== $expected) {
            abort(403, 'Invalid Telegram webhook secret.');
        }

        return $next($request);
    }
}
