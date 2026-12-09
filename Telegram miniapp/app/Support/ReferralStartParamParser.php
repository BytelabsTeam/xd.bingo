<?php

namespace App\Support;

class ReferralStartParamParser
{
    private const PREFIX = 'ref_';

    private const MAX_CODE_LENGTH = 16;

    public static function parse(?string $startParam): ?string
    {
        if ($startParam === null || $startParam === '') {
            return null;
        }

        if (! str_starts_with($startParam, self::PREFIX)) {
            return null;
        }

        $code = strtoupper(substr($startParam, strlen(self::PREFIX)));

        if ($code === '' || strlen($code) > self::MAX_CODE_LENGTH) {
            return null;
        }

        return $code;
    }

    public static function parseFromInitData(string $initData): ?string
    {
        if ($initData === '') {
            return null;
        }

        parse_str($initData, $params);
        $startParam = $params['start_param'] ?? null;

        return is_string($startParam) ? self::parse($startParam) : null;
    }
}
