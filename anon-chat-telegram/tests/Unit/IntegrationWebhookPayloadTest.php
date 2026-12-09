<?php

namespace Tests\Unit;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IntegrationWebhookPayloadTest extends TestCase
{
    #[Test]
    public function it_parses_core_webhook_envelope(): void
    {
        $payload = IntegrationWebhookPayload::fromArray([
            'event_id' => '550e8400-e29b-41d4-a716-446655440000',
            'event_type' => 'ChatMessageReceived',
            'platform' => 'Telegram',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => ['body' => 'Hello'],
        ]);

        $this->assertSame(MemberEventType::ChatMessageReceived, $payload->eventType);
        $this->assertSame(Platform::Telegram, $payload->platform);
        $this->assertSame('Hello', $payload->data['body']);
    }
}
