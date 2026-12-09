<?php

namespace App\Services\Discovery;

use Carbon\CarbonImmutable;

final class DiscoveryPeriod
{
    public function intervalSeconds(int $intervalMinutes): int
    {
        return max(1, $intervalMinutes) * 60;
    }

    public function periodKey(int $intervalMinutes, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? now()->getTimestamp();
        $bucket = intdiv($ts, $this->intervalSeconds($intervalMinutes));

        return (string) $bucket;
    }

    public function periodStartsAt(int $intervalMinutes, ?int $timestamp = null): CarbonImmutable
    {
        $ts = $timestamp ?? now()->getTimestamp();
        $bucket = intdiv($ts, $this->intervalSeconds($intervalMinutes));

        return CarbonImmutable::createFromTimestampUTC($bucket * $this->intervalSeconds($intervalMinutes));
    }

    public function periodEndsAt(int $intervalMinutes, ?int $timestamp = null): CarbonImmutable
    {
        return $this->periodStartsAt($intervalMinutes, $timestamp)
            ->addSeconds($this->intervalSeconds($intervalMinutes));
    }

    public function refreshInSeconds(int $intervalMinutes, ?int $timestamp = null): int
    {
        $now = $timestamp ?? now()->getTimestamp();
        $ends = $this->periodEndsAt($intervalMinutes, $now);

        return max(0, $ends->getTimestamp() - $now);
    }
}
