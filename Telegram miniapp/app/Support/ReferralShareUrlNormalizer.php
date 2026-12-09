<?php

namespace App\Support;

/**
 * Normalizes Telegram referral share links from Core/admin templates.
 *
 * Broken examples seen in the wild:
 * - https://t.me/something/miniapp?startapp=ref_CODE  (placeholder bot)
 * - t.me/XD_AppBot/miniapp?DVRVWVW7
 * - https://t.me/Bot/miniapp?startapp=DVRVWVW7  (missing ref_)
 *
 * Correct Direct Mini App form:
 * - https://t.me/<bot>/<app>?startapp=ref_<CODE>
 *
 * When `telegram.bot_username` is set, Telegram links are always rebuilt with
 * that bot (Core templates must not win with a placeholder like "something").
 */
class ReferralShareUrlNormalizer
{
    private const PREFIX = 'ref_';

    private const MAX_CODE_LENGTH = 16;

    public static function startParam(string $code): string
    {
        return self::PREFIX.strtoupper(trim($code));
    }

    public static function normalize(?string $raw, string $code): ?string
    {
        $code = strtoupper(trim($code));
        if ($code === '' || strlen($code) > self::MAX_CODE_LENGTH || ! preg_match('/^[A-Z0-9]+$/', $code)) {
            return self::blankToNull($raw);
        }

        $configured = self::buildDefault($code);
        $raw = trim((string) $raw);

        if ($raw === '') {
            return $configured;
        }

        if (! preg_match('#^https?://#i', $raw)) {
            $raw = 'https://'.ltrim($raw, '/');
        }

        $parts = parse_url($raw);
        if ($parts === false || empty($parts['host'])) {
            return $configured ?? $raw;
        }

        $host = strtolower((string) $parts['host']);
        // Non-Telegram (e.g. Core web /invite/) — rebuild as Direct Mini App link.
        if ($host !== 't.me' && ! str_ends_with($host, '.t.me')) {
            return $configured;
        }

        // Prefer the platform-configured bot/app whenever available.
        if ($configured !== null) {
            return $configured;
        }

        $startParam = self::startParam($code);
        $path = trim((string) ($parts['path'] ?? ''), '/');
        $segments = $path === '' ? [] : explode('/', $path);
        $scheme = $parts['scheme'] ?? 'https';
        $base = $scheme.'://'.$parts['host'];

        if (count($segments) >= 2) {
            return $base.'/'.$segments[0].'/'.$segments[1].'?startapp='.rawurlencode($startParam);
        }

        if (count($segments) === 1) {
            return $base.'/'.$segments[0].'?start='.rawurlencode($startParam);
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $shareUrls
     * @return array<string, string>
     */
    public static function normalizeMap(array $shareUrls, string $code): array
    {
        $out = [];
        foreach ($shareUrls as $key => $url) {
            if (! is_string($key)) {
                continue;
            }

            // Keep non-Telegram platform templates (Web/Bale/…) as Core sent them.
            if ($key !== 'Telegram') {
                $out[$key] = is_string($url) ? $url : '';

                continue;
            }

            $normalized = is_string($url) ? self::normalize($url, $code) : null;
            $out[$key] = $normalized ?? '';
        }

        return $out;
    }

    public static function buildDefault(string $code): ?string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }

        $bot = ltrim((string) config('telegram.bot_username', ''), '@');
        $app = (string) config('telegram.miniapp_short_name', 'miniapp');
        if ($bot === '' || $app === '') {
            return null;
        }

        return 'https://t.me/'.$bot.'/'.$app.'?startapp='.rawurlencode(self::startParam($code));
    }

    private static function blankToNull(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        return $raw === '' ? null : $raw;
    }
}
