<?php

namespace App\Collectors;

use App\Enums\ActionQueue;
use Illuminate\Support\Facades\Queue;
use Spatie\Prometheus\Collectors\Collector;
use Spatie\Prometheus\Facades\Prometheus;

class NahsenasQueueDepthCollector implements Collector
{
    public function register(): void
    {
        $connection = (string) config('queue.default', 'redis');

        Prometheus::addGauge('Queue depth')
            ->name('queue_depth')
            ->namespace('nahsenas')
            ->helpText('Pending jobs per action queue on the default queue connection')
            ->label('connection')
            ->label('queue')
            ->value(function () use ($connection): array {
                $samples = [];

                foreach (ActionQueue::cases() as $actionQueue) {
                    try {
                        $size = Queue::connection($connection)->size($actionQueue->value);
                    } catch (\Throwable) {
                        $size = 0;
                    }

                    $samples[] = [$size, [$connection, $actionQueue->value]];
                }

                return $samples;
            });
    }
}
