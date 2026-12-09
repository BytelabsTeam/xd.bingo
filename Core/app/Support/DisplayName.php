<?php

namespace App\Support;

/**
 * Member display names: Persian + English letters only (no spaces, digits, or punctuation).
 */
final class DisplayName
{
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 255;

    public const MAX_LENGTH_ONBOARDING = 64;

    /**
     * Latin A–Z/a–z plus Arabic/Persian letters used in Farsi names
     * (including پ چ ژ ک گ ی). No spaces, digits, or symbols.
     */
    public const PATTERN = '/^[a-zA-Z\x{0621}-\x{063A}\x{0641}-\x{064A}\x{067E}\x{0686}\x{0698}\x{06A9}\x{06AF}\x{06CC}]+$/u';

    public static function matchesCharset(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    public static function isValid(string $value, int $maxLength = self::MAX_LENGTH): bool
    {
        $length = mb_strlen($value);

        if ($length < self::MIN_LENGTH || $length > $maxLength) {
            return false;
        }

        return self::matchesCharset($value);
    }

    /**
     * Admin scan helper: same rules as isValid, but spaces are ignored for detection.
     * "Ali Reza" passes; "Ali." / "Ali123" fail.
     */
    public static function isValidIgnoringSpaces(string $value, int $maxLength = self::MAX_LENGTH): bool
    {
        $withoutSpaces = preg_replace('/\s+/u', '', $value) ?? '';

        return self::isValid($withoutSpaces, $maxLength);
    }
}
