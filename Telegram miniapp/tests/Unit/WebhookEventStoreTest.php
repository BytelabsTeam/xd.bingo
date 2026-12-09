<?php

namespace Tests\Unit;

use App\Services\Webhook\WebhookEventStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebhookEventStoreTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_deduplicates_event_ids(): void
    {
        $store = app(WebhookEventStore::class);

        $this->assertTrue($store->recordIfNew('evt-1', 'ChatMessageReceived', '123'));
        $this->assertFalse($store->recordIfNew('evt-1', 'ChatMessageReceived', '123'));
    }
}
