<?php

namespace App\Jobs;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\ActionQueue;
use App\Services\Integration\IntegrationWebhookClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchIntegrationWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries;

    /** @var array<int, int> */
    public array $backoff;

    public function __construct(
        public readonly string $webhookUrl,
        public readonly IntegrationWebhookPayload $payload,
    ) {
        $this->onQueue(ActionQueue::IntegrationWebhookDispatch->value);
        $this->tries = (int) config('nahsenas.integration_webhook.max_attempts', 3);
        $this->backoff = config('nahsenas.integration_webhook.backoff_seconds', [10, 60, 300]);
    }

    public function handle(IntegrationWebhookClient $client): void
    {
        $status = $client->post(
            $this->webhookUrl,
            $this->payload,
            $this->payload->platform->value,
        );

        if ($status >= 400) {
            throw new \RuntimeException("Integration webhook returned HTTP {$status}");
        }
    }
}
