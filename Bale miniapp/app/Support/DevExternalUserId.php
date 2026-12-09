<?php

namespace App\Support;

use Illuminate\Http\Request;

class DevExternalUserId
{
    public static function resolve(Request $request): string
    {
        if (config('app.debug')) {
            $header = $request->header('X-Dev-Telegram-User-Id');
            if (is_string($header) && trim($header) !== '') {
                return trim($header);
            }
        }

        $fromQuery = $request->query('external_user_id');
        if (is_string($fromQuery) && trim($fromQuery) !== '') {
            return trim($fromQuery);
        }

        $fromInput = $request->input('external_user_id');
        if (is_string($fromInput) && trim($fromInput) !== '') {
            return trim($fromInput);
        }

        return (string) config('miniapp.dev_user_id', '123456789');
    }
}
