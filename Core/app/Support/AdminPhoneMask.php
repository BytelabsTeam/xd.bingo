<?php

namespace App\Support;

final class AdminPhoneMask
{
    public static function mask(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }

        if (strlen($digits) < 4) {
            return '****';
        }

        $lastFour = substr($digits, -4);
        $prefix = substr($digits, 0, 2);

        return $prefix.'** ***'.$lastFour;
    }
}
