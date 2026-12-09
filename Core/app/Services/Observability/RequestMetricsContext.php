<?php

namespace App\Services\Observability;

class RequestMetricsContext
{
    public float $dbSeconds = 0.0;

    public float $redisSeconds = 0.0;

    public float $externalHttpSeconds = 0.0;

    public int $queryCount = 0;

    public ?float $startedAt = null;

    public function addDbTime(float $seconds): void
    {
        $this->dbSeconds += $seconds;
        $this->queryCount++;
    }

    public function addRedisTime(float $seconds): void
    {
        $this->redisSeconds += $seconds;
    }

    public function addExternalHttpTime(float $seconds): void
    {
        $this->externalHttpSeconds += $seconds;
    }

    public function appSeconds(float $totalSeconds): float
    {
        $accounted = $this->dbSeconds + $this->redisSeconds + $this->externalHttpSeconds;

        return max(0.0, $totalSeconds - $accounted);
    }
}
