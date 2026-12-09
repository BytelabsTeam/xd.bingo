<?php

namespace App\Listeners;

use App\Services\Observability\ExecutionLogContext;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;

class AssignQueueLogContext
{
    private static ?ExecutionLogContext $previousExecutionContext = null;

    /** @var array<string, mixed>|null */
    private static ?array $previousSharedContext = null;

    public function handleProcessing(JobProcessing $event): void
    {
        if (app()->bound(ExecutionLogContext::class)) {
            self::$previousExecutionContext = app(ExecutionLogContext::class);
        }

        self::$previousSharedContext = Log::sharedContext();

        $job = $this->jobName($event);
        $queue = $event->job->getQueue() ?: 'default';
        $context = ExecutionLogContext::fromQueueJob($job, $queue);

        app()->instance(ExecutionLogContext::class, $context);
        Log::shareContext($context->toLogContext());
    }

    public function handleFinished(JobProcessed|JobFailed $event): void
    {
        if (self::$previousExecutionContext instanceof ExecutionLogContext) {
            app()->instance(ExecutionLogContext::class, self::$previousExecutionContext);
        } else {
            app()->forgetInstance(ExecutionLogContext::class);
        }

        Log::flushSharedContext();

        if (self::$previousSharedContext !== null && self::$previousSharedContext !== []) {
            Log::shareContext(self::$previousSharedContext);
        }

        self::$previousExecutionContext = null;
        self::$previousSharedContext = null;
    }

    private function jobName(JobProcessing $event): string
    {
        $payload = $event->job->payload();
        $command = $payload['displayName'] ?? $payload['job'] ?? 'unknown';

        return class_basename((string) $command);
    }
}
