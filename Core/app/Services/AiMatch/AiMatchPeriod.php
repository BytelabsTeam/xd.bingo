<?php

namespace App\Services\AiMatch;

use Carbon\CarbonImmutable;

final class AiMatchPeriod
{
    private const TIMEZONE = 'Asia/Tehran';

    public function periodKey(?int $timestamp = null): string
    {
        return $this->periodStart($timestamp)->toDateString();
    }

    public function expiresAt(?int $timestamp = null): CarbonImmutable
    {
        return $this->periodStart($timestamp)->addDay();
    }

    public function ttlSeconds(?int $timestamp = null): int
    {
        $ends = $this->expiresAt($timestamp);

        return max(1, $ends->getTimestamp() - $this->wallClock($timestamp)->getTimestamp());
    }

    public function refreshInSeconds(?int $timestamp = null): int
    {
        return $this->ttlSeconds($timestamp);
    }

    private function periodStart(?int $timestamp = null): CarbonImmutable
    {
        return $this->wallClock($timestamp)->startOfDay();
    }

    private function wallClock(?int $timestamp = null): CarbonImmutable
    {
        if ($timestamp !== null) {
            return CarbonImmutable::createFromTimestamp($timestamp, self::TIMEZONE);
        }

        return CarbonImmutable::now(self::TIMEZONE);
    }
}
