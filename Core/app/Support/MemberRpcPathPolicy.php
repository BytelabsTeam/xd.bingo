<?php

namespace App\Support;

/**
 * Paths that remain HTTP-only must not be invoked via client-member-rpc.
 * Everything else under the former member product API is WS-invokable.
 */
final class MemberRpcPathPolicy
{
    /**
     * @return list<string>
     */
    public static function httpOnlyPrefixes(): array
    {
        return [
            'auth/phone',
            'account/login',
            'account/logout',
            'account/me',
            'account/active-platform',
            'account/link-platform',
            'account/platform-sync',
            'account/member-token',
            'integration/',
            'realtime/token',
            'realtime/config',
            'broadcasting/auth',
            'location/',
            'chat/media',
            'payments/',
            'plans/purchase/initiate',
            'push-subscriptions',
            'anonymous-link/resolve',
            'anonymous-link/send',
            'profile/avatar',
            'dev/',
            'admin/',
            'miniapp/bootstrap',
        ];
    }

    /**
     * Exact paths that stay on HTTP for POST only (multipart uploads, or contract 5.16.0 chat send).
     * GET list / other methods on the same path remain WS-invokable when not http-only.
     *
     * @return list<string>
     */
    public static function httpOnlyExactPaths(): array
    {
        return [
            'profile/photos',
            'ai-onboarding/photos',
            'chat/messages',
        ];
    }

    public static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'api/')) {
            $path = substr($path, 4);
        }

        return $path;
    }

    public static function isHttpOnly(string $path, ?string $method = null): bool
    {
        $path = self::normalizePath($path);
        $method = $method !== null ? strtoupper($method) : null;

        foreach (self::httpOnlyExactPaths() as $exact) {
            // POST-only exact paths — do not treat GET list / DELETE / reorder /
            // set-primary (profile/photos/{id}/…) or GET chat/messages as HTTP-only.
            if ($path === $exact) {
                return $method === null || $method === 'POST';
            }
        }

        foreach (self::httpOnlyPrefixes() as $prefix) {
            if (str_ends_with($prefix, '/')) {
                if (str_starts_with($path, $prefix) || $path === rtrim($prefix, '/')) {
                    return true;
                }

                continue;
            }

            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    public static function isInvokable(string $path, ?string $method = null): bool
    {
        $path = self::normalizePath($path);

        if ($path === '' || str_contains($path, '..')) {
            return false;
        }

        return ! self::isHttpOnly($path, $method);
    }
}
