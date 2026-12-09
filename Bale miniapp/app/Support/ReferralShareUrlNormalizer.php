<?php

namespace App\Support;

/**
 * Normalizes Bale referral share links from Core/admin templates.
 *
 * Correct Direct Mini App form:
 * - https://ble.ir/<bot>?startapp=ref_<CODE>
 *
 * When `telegram.bot_username` is set, links are always rebuilt with that bot.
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
        $isBale = $host === 'ble.ir' || str_ends_with($host, '.ble.ir');

        if (! $isBale) {
            return $configured;
        }

        if ($configured !== null) {
            return $configured;
        }

        $startParam = self::startParam($code);
        $path = trim((string) ($parts['path'] ?? ''), '/');
        $segments = $path === '' ? [] : explode('/', $path);
        $scheme = $parts['scheme'] ?? 'https';
        $base = $scheme.'://'.$parts['host'];

        if (count($segments) >= 1) {
            return $base.'/'.$segments[0].'?startapp='.rawurlencode($startParam);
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

            if ($key !== 'Bale') {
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
        if ($bot === '') {
            return null;
        }

        return 'https://ble.ir/'.$bot.'?startapp='.rawurlencode(self::startParam($code));
    }

    private static function blankToNull(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        return $raw === '' ? null : $raw;
    }
}
