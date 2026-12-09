<?php

namespace App\Services\Webhook;

use App\Models\ProcessedWebhookEvent;

class WebhookEventStore
{
    public function recordIfNew(string $eventId, string $eventType, ?string $externalUserId = null): bool
    {
        if (ProcessedWebhookEvent::query()->where('event_id', $eventId)->exists()) {
            return false;
        }

        ProcessedWebhookEvent::query()->create([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'external_user_id' => $externalUserId,
            'processed_at' => now(),
        ]);

        return true;
    }

    public function forget(string $eventId): void
    {
        ProcessedWebhookEvent::query()->where('event_id', $eventId)->delete();
    }
}
