<?php

namespace App\Services\Auth;

use Illuminate\Validation\ValidationException;

class PhoneNormalizer
{
    public function normalize(string $input): string
    {
        $digits = preg_replace('/\D+/', '', trim($input)) ?? '';

        if (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (! preg_match('/^9\d{9}$/', $digits)) {
            throw ValidationException::withMessages([
                'phone' => [__('validation.iranian_mobile')],
            ]);
        }

        return '+98'.$digits;
    }

    /**
     * @return list<string>
     */
    public function matchCandidates(string $normalized): array
    {
        $digits = substr($normalized, 3);

        return array_values(array_unique([
            $normalized,
            '0'.$digits,
            '98'.$digits,
            $digits,
        ]));
    }
}
