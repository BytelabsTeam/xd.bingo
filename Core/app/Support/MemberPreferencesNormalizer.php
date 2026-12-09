<?php

namespace App\Support;

final class MemberPreferencesNormalizer
{
    /** @return array<string, mixed> */
    public static function normalize(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }
}
