<?php

namespace App\Services\Observability;

class ReadModelMetricsRecorder
{
    public function __construct(
        private readonly NahsenasMetrics $metrics,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function get(string $keyFamily, callable $callback): mixed
    {
        return $this->timed($keyFamily, 'get', function () use ($callback): array {
            $value = $callback();

            return [
                'value' => $value,
                'result' => $value === null ? 'miss' : 'hit',
            ];
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function put(string $keyFamily, callable $callback): mixed
    {
        return $this->timed($keyFamily, 'put', function () use ($callback): array {
            return [
                'value' => $callback(),
                'result' => 'write',
            ];
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function forget(string $keyFamily, callable $callback): mixed
    {
        return $this->timed($keyFamily, 'forget', function () use ($callback): array {
            return [
                'value' => $callback(),
                'result' => 'write',
            ];
        });
    }

    /**
     * @template T
     *
     * @param  callable(): array{value: T, result: string}  $callback
     * @return T
     */
    private function timed(string $keyFamily, string $operation, callable $callback): mixed
    {
        if (! $this->metrics->enabled()) {
            $payload = $callback();

            return $payload['value'];
        }

        $started = microtime(true);
        $payload = $callback();
        $seconds = microtime(true) - $started;

        $this->metrics->recordReadModel($keyFamily, $operation, $payload['result'], $seconds);

        if (app()->bound(RequestMetricsContext::class)) {
            app(RequestMetricsContext::class)->addRedisTime($seconds);
        }

        return $payload['value'];
    }
}
