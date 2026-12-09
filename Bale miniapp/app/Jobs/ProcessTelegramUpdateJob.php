<?php

namespace App\Jobs;

use App\DTO\Telegram\TelegramUpdateData;
use App\Exceptions\TelegramRateLimitException;
use App\Services\Conversation\ConversationOrchestrator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Delayed retry only — used when Telegram returns HTTP 429 during webhook handling.
 * Normal updates are processed synchronously in {@see \App\Http\Controllers\Api\TelegramWebhookController}.
 */
class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public TelegramUpdateData $update,
    ) {}

    public function handle(ConversationOrchestrator $orchestrator): void
    {
        try {
            $orchestrator->process($this->update);
        } catch (TelegramRateLimitException $e) {
            self::dispatch($this->update)->delay(now()->addSeconds($e->retryAfter));
        }
    }
}
