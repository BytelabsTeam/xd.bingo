<?php

namespace App\Services\Observability;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

class RouteGroupResolver
{
    public function resolve(Request $request): string
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            $path = trim($request->path(), '/');

            return $path === '' ? 'root' : $this->normalizePath($path);
        }

        $uri = $route->uri();

        if ($uri !== '') {
            return $this->normalizePath($uri);
        }

        return $this->normalizePath(trim($request->path(), '/'));
    }

    private function normalizePath(string $path): string
    {
        $path = Str::lower($path);

        return (string) preg_replace('/\{[^}]+\}/', '{param}', $path);
    }
}
