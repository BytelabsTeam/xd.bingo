<?php

namespace App\Support;

/**
 * Resolves which Core origin the BFF should call server-to-server.
 *
 * On cPanel the Mini App often has:
 *   NAHSENAS_CORE_BASE_URL=http://172.17.0.1:8093   (Docker bridge — unreachable)
 *   VITE_NAHSENAS_CORE_BASE_URL=https://chat.example.com  (public — works)
 *
 * A standalone test.php / browser can hit the public URL while Laravel Http to
 * 172.17.0.1 times out — which surfaces as Mini App "ارتباط با سرور برقرار نشد".
 */
final class NahsenasCoreUrl
{
    public static function s2sBaseUrl(): string
    {
        $configured = rtrim((string) config('nahsenas.core_base_url'), '/');
        $browser = rtrim((string) (config('nahsenas.browser_core_base_url') ?: ''), '/');

        if (
            $browser !== ''
            && $browser !== $configured
            && self::isPrivateOrLocalHost($configured)
            && self::isPublicHttpUrl($browser)
        ) {
            return $browser;
        }

        return $configured;
    }

    public static function browserBaseUrl(): string
    {
        $browser = rtrim((string) (config('nahsenas.browser_core_base_url') ?: ''), '/');

        return $browser !== '' ? $browser : self::s2sBaseUrl();
    }

    public static function isPrivateOrLocalHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        if (in_array($host, ['localhost', 'reverb', 'nahsenas-reverb', 'core', 'nahsenas-core'], true)) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }

    public static function isPublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        return ! self::isPrivateOrLocalHost($url);
    }

    /**
     * Production Reverb is usually terminated on 443 (/app), not bare :8080.
     *
     * @return array{host: string, port: string, scheme: string, auth_endpoint: string}
     */
    public static function browserRealtime(): array
    {
        $host = trim((string) config('realtime.host', ''));
        $port = trim((string) config('realtime.port', ''));
        $scheme = trim((string) config('realtime.scheme', ''));
        $auth = trim((string) config('realtime.auth_endpoint', ''));
        $browserCore = self::browserBaseUrl();

        $isProd = (string) config('app.env') === 'production';
        $hostIsPublic = $host !== '' && ! self::isPrivateOrLocalHost('https://'.$host);

        if ($hostIsPublic && ($isProd || $scheme === 'https') && ($port === '8080' || $port === '')) {
            $port = '443';
        }

        if ($hostIsPublic && $isProd && ($scheme === '' || $scheme === 'http')) {
            $scheme = 'https';
        }

        if ($auth === '' && $browserCore !== '') {
            $auth = $browserCore.'/api/broadcasting/auth';
        }

        return [
            'host' => $host,
            'port' => $port,
            'scheme' => $scheme,
            'auth_endpoint' => $auth,
        ];
    }
}
