<?php

namespace App\Services\Webhook;

use Illuminate\Support\Facades\Log;
use Throwable;

class WebhookLogger
{
    private const PREFIX = '[nahsenas-webhook]';

    /**
     * @param  array<string, mixed>  $context
     */
    public function received(string $eventId, string $eventType, string $externalUserId): void
    {
        $this->info('received', [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'external_user_id' => $externalUserId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function info(string $step, array $context = []): void
    {
        Log::info(self::PREFIX.' '.$step, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function warning(string $step, array $context = []): void
    {
        Log::warning(self::PREFIX.' '.$step, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function error(string $step, Throwable $exception, array $context = []): void
    {
        Log::error(self::PREFIX.' '.$step, array_merge($context, [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]));
    }
}
