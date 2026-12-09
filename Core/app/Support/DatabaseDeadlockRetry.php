<?php

namespace App\Support;

use Illuminate\Database\QueryException;

final class DatabaseDeadlockRetry
{
    private const MAX_ATTEMPTS = 3;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        $attempt = 0;

        while (true) {
            try {
                return $callback();
            } catch (QueryException $exception) {
                $attempt++;

                if ($attempt >= self::MAX_ATTEMPTS || ! self::isRetryable($exception)) {
                    throw $exception;
                }

                usleep(random_int(10_000, 50_000) * $attempt);
            }
        }
    }

    private static function isRetryable(QueryException $exception): bool
    {
        if ($exception->getCode() === '40001') {
            return true;
        }

        $sqlState = $exception->errorInfo[0] ?? null;

        if ($sqlState === '40001') {
            return true;
        }

        $driverCode = $exception->errorInfo[1] ?? null;
        if ($driverCode === 1020 || $driverCode === '1020') {
            return true;
        }

        $message = $exception->getMessage();

        return str_contains($message, '1213')
            || str_contains($message, '1020')
            || str_contains($message, 'Record has changed since last read');
    }
}
