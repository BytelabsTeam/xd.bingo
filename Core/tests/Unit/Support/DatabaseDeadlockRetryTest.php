<?php

namespace Tests\Unit\Support;

use App\Support\DatabaseDeadlockRetry;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DatabaseDeadlockRetryTest extends TestCase
{
    public function test_retries_on_record_changed_since_last_read_then_succeeds(): void
    {
        $attempts = 0;

        $result = DatabaseDeadlockRetry::run(function () use (&$attempts): string {
            $attempts++;

            if ($attempts < 2) {
                throw $this->queryException(
                    'HY000',
                    1020,
                    "SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'user_platforms'",
                );
            }

            return 'ok';
        });

        $this->assertSame('ok', $result);
        $this->assertSame(2, $attempts);
    }

    public function test_retries_on_deadlock_error_1213(): void
    {
        $attempts = 0;

        $result = DatabaseDeadlockRetry::run(function () use (&$attempts): string {
            $attempts++;

            if ($attempts < 2) {
                throw $this->queryException(
                    '40001',
                    1213,
                    'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction',
                );
            }

            return 'ok';
        });

        $this->assertSame('ok', $result);
        $this->assertSame(2, $attempts);
    }

    public function test_rethrows_after_max_attempts_for_1020(): void
    {
        $attempts = 0;
        $exception = $this->queryException(
            'HY000',
            1020,
            "SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'user_platforms'",
        );

        try {
            DatabaseDeadlockRetry::run(function () use (&$attempts, $exception): never {
                $attempts++;
                throw $exception;
            });
            $this->fail('Expected QueryException to be rethrown.');
        } catch (QueryException $caught) {
            $this->assertSame($exception, $caught);
            $this->assertSame(3, $attempts);
        }
    }

    public function test_does_not_retry_non_concurrency_query_exception(): void
    {
        $attempts = 0;
        $exception = $this->queryException(
            '23000',
            1062,
            'SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry',
        );

        try {
            DatabaseDeadlockRetry::run(function () use (&$attempts, $exception): never {
                $attempts++;
                throw $exception;
            });
            $this->fail('Expected QueryException to be rethrown.');
        } catch (QueryException $caught) {
            $this->assertSame($exception, $caught);
            $this->assertSame(1, $attempts);
        }
    }

    public function test_does_not_retry_non_query_exceptions(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');

        DatabaseDeadlockRetry::run(function (): never {
            throw new RuntimeException('boom');
        });
    }

    private function queryException(string $sqlState, int $driverCode, string $message): QueryException
    {
        $previous = new PDOException($message, (int) $sqlState);
        $previous->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('mysql', 'update user_platforms set last_seen_at = ?', [], $previous);
    }
}
