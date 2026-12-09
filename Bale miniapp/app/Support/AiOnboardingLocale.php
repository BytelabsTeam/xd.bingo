<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Resolves the `Accept-Language` value to send to Core's AI onboarding endpoints
 * (PLATFORM_INTEGRATION.md §2.1: "Send Accept-Language: fa (or en) ... defaults to fa").
 */
final class AiOnboardingLocale
{
    public const DEFAULT = 'fa';

    /** @var list<string> */
    private const SUPPORTED = ['fa', 'en'];

    public static function resolveFromRequest(Request $request): string
    {
        $header = (string) $request->header('Accept-Language', '');

        return self::normalize($header);
    }

    public static function normalize(?string $locale): string
    {
        $candidate = strtolower(trim((string) $locale));

        foreach (self::SUPPORTED as $supported) {
            if (str_starts_with($candidate, $supported)) {
                return $supported;
            }
        }

        return self::DEFAULT;
    }
}
