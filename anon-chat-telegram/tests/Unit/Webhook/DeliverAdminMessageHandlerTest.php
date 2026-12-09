<?php

namespace Tests\Unit\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Webhook\Handlers\DeliverAdminMessageHandler;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Support\Str;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverAdminMessageHandlerTest extends TestCase
{
    public function test_delivers_plain_text_body(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverAdminMessageHandler($bot, app(WebhookLogger::class));

        $handler->deliver($this->payload([
            'body' => 'Hello from admin',
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame('Hello from admin', $bot->sent[0]['text']);
        $this->assertSame('42', (string) $bot->sent[0]['chat_id']);
    }

    public function test_delivers_photo_with_caption(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverAdminMessageHandler($bot, app(WebhookLogger::class));

        $handler->deliver($this->payload([
            'body' => 'Photo caption',
            'media_kind' => 'Image',
            'media_url' => 'https://cdn.example/a.jpg',
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame('photo', $bot->sent[0]['type'] ?? null);
        $this->assertSame('https://cdn.example/a.jpg', $bot->sent[0]['params']['photo']);
        $this->assertSame('Photo caption', $bot->sent[0]['params']['caption']);
    }

    public function test_delivers_video_with_caption(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverAdminMessageHandler($bot, app(WebhookLogger::class));

        $handler->deliver($this->payload([
            'body' => 'Video caption',
            'media_kind' => 'Video',
            'media_url' => 'https://cdn.example/a.mp4',
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame('video', $bot->sent[0]['type'] ?? null);
        $this->assertSame('https://cdn.example/a.mp4', $bot->sent[0]['params']['video']);
        $this->assertSame('Video caption', $bot->sent[0]['params']['caption']);
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::AdminMessage,
            platform: Platform::Telegram,
            externalUserId: '42',
            occurredAt: now()->toIso8601String(),
            data: $data,
        );
    }
}
