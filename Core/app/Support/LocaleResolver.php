<?php

namespace App\Support;

use Illuminate\Http\Request;

class LocaleResolver
{
    public static function fromAcceptLanguage(?string $header, string $default = 'fa'): string
    {
        $locale = strtolower(substr((string) ($header ?? $default), 0, 2));

        return in_array($locale, ['fa', 'en'], true) ? $locale : $default;
    }

    public static function fromRequest(Request $request, string $default = 'fa'): string
    {
        return self::fromAcceptLanguage($request->header('Accept-Language'), $default);
    }
}
