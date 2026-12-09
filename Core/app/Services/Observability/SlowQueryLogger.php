<?php

namespace App\Services\Observability;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SlowQueryLogger
{
    public function __construct(
        private readonly DbQueryAnalyzer $analyzer,
    ) {}

    public function log(object $query): void
    {
        $connection = $query->connectionName ?? 'default';
        $operation = $this->analyzer->operation($query->sql);
        $tableGroup = $this->analyzer->tableGroup($query->sql);
        $execution = $this->executionContext();

        try {
            Log::channel('performance')->warning('slow_db_query', array_filter([
                'event' => 'slow_db_query',
                'scope' => $execution?->scope ?? 'console',
                'endpoint' => $execution?->endpoint,
                'action' => $execution?->action,
                'job' => $execution?->job,
                'service' => $this->callingService(),
                'connection' => $connection,
                'operation' => $operation,
                'table_group' => $tableGroup,
                'duration_ms' => (int) round($query->time),
                'sql' => Str::limit($query->sql, 1000),
            ], fn (mixed $value): bool => $value !== null && $value !== ''));
        } catch (\Throwable) {
            // Observability must never fail the request (e.g. log file permissions).
        }
    }

    private function executionContext(): ?ExecutionLogContext
    {
        if (! app()->bound(ExecutionLogContext::class)) {
            return null;
        }

        return app(ExecutionLogContext::class);
    }

    private function callingService(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $frame) {
            $class = $frame['class'] ?? null;

            if (! is_string($class) || ! str_starts_with($class, 'App\\Services\\')) {
                continue;
            }

            return class_basename($class);
        }

        return null;
    }
}
