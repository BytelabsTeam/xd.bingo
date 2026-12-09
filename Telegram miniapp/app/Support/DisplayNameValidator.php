<?php

namespace App\Support;

/**
 * Display-name rules shared by bot profile edit (and any Platform-side writes).
 * Letters only: Latin A–Z / a–z and Persian/Arabic letter forms — no spaces,
 * digits, punctuation, ZWNJ, or diacritics.
 */
final class DisplayNameValidator
{
    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 64;

    public const MIN_LENGTH_MESSAGE = 'نام باید حداقل ۳ حرف باشد.';

    public const LETTERS_ONLY_MESSAGE = 'باید فقط شامل حروف انگلیسی یا فارسی باشه هیچ چیز دیگه‌ای نمی‌تونید اضافه کنید';

    public const MAX_LENGTH_MESSAGE = 'نام نباید بیشتر از ۶۴ حرف باشد.';

    /**
     * Persian/Arabic letters: ء–غ, ف–ي, plus پ چ ژ ک گ ی.
     */
    private const LETTERS_PATTERN = '/^[A-Za-z\x{0621}-\x{063A}\x{0641}-\x{064A}\x{067E}\x{0686}\x{0698}\x{06A9}\x{06AF}\x{06CC}]+$/u';

    /**
     * @return array{ok: true, value: string}|array{ok: false, message: string}
     */
    public static function validate(string $raw): array
    {
        $value = trim($raw);
        $length = mb_strlen($value);

        if ($length < self::MIN_LENGTH) {
            return ['ok' => false, 'message' => self::MIN_LENGTH_MESSAGE];
        }

        if ($length > self::MAX_LENGTH) {
            return ['ok' => false, 'message' => self::MAX_LENGTH_MESSAGE];
        }

        if (preg_match(self::LETTERS_PATTERN, $value) !== 1) {
            return ['ok' => false, 'message' => self::LETTERS_ONLY_MESSAGE];
        }

        return ['ok' => true, 'value' => $value];
    }

    public static function isValid(string $raw): bool
    {
        return self::validate($raw)['ok'] === true;
    }

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertValid(string $raw): string
    {
        $result = self::validate($raw);
        if ($result['ok'] !== true) {
            throw new \InvalidArgumentException($result['message']);
        }

        return $result['value'];
    }
}
