<?php

namespace App\Http\Middleware;

use App\Support\LocaleResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocaleFromAcceptLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(LocaleResolver::fromRequest($request));

        return $next($request);
    }
}
