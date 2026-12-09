<?php

namespace App\Listeners;

use App\Services\Observability\NahsenasMetrics;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RecordQueueJobMetrics
{
    /** @var array<string, float> */
    private static array $startedAt = [];

    public function __construct(
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function handleProcessing(JobProcessing $event): void
    {
        if (! $this->metrics->enabled()) {
            return;
        }

        self::$startedAt[$this->jobKey($event)] = microtime(true);
    }

    public function handleProcessed(JobProcessed $event): void
    {
        if (! $this->metrics->enabled()) {
            return;
        }

        $job = $this->jobName($event);
        $queue = $this->queueName($event);
        $duration = $this->duration($event);

        $this->metrics->recordQueueJob($job, $queue, 'processed', $duration);
    }

    public function handleFailed(JobFailed $event): void
    {
        if (! $this->metrics->enabled()) {
            return;
        }

        $job = $this->jobName($event);
        $queue = $this->queueName($event);
        $duration = $this->duration($event);

        $this->metrics->recordQueueJob($job, $queue, 'failed', $duration);

        Log::channel('queue')->error('Queue job failed', [
            'job' => $job,
            'queue' => $queue,
            'connection' => $event->connectionName,
            'exception' => $event->exception::class,
            'message' => Str::limit($event->exception->getMessage(), 500),
        ]);
    }

    private function duration(JobProcessed|JobFailed $event): float
    {
        $key = $this->jobKey($event);
        $started = self::$startedAt[$key] ?? microtime(true);
        unset(self::$startedAt[$key]);

        return microtime(true) - $started;
    }

    private function jobKey(JobProcessing|JobProcessed|JobFailed $event): string
    {
        return $event->job->getJobId() ?? spl_object_hash($event->job);
    }

    private function jobName(JobProcessed|JobFailed $event): string
    {
        $payload = $event->job->payload();
        $command = $payload['displayName'] ?? $payload['job'] ?? 'unknown';

        return class_basename((string) $command);
    }

    private function queueName(JobProcessed|JobFailed $event): string
    {
        return $event->job->getQueue() ?: 'default';
    }
}
