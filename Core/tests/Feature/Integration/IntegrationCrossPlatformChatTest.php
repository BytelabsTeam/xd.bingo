<?php

namespace Tests\Feature\Integration;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationCrossPlatformChatTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    public function test_chat_message_from_integration_dispatches_webhook_to_recipient_active_platform_only(): void
    {
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $recipient = User::factory()->create(['active_platform' => Platform::Telegram]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-recipient',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-recipient',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $sender = User::factory()->create();
        
        

        UserPlatform::query()->create([
            'user_id' => $sender->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-sender-e1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'cross-platform hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders('bale-sender-e1'))->assertAccepted();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === self::TELEGRAM_WEBHOOK_URL
            && $request['external_user_id'] === 'tg-recipient'
            && $request['event_type'] === 'ChatMessageReceived');
    }

    public function test_recipient_switching_active_platform_routes_next_chat_webhook_to_bale(): void
    {
        $recipient = User::factory()->create(['active_platform' => Platform::Telegram]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-recipient-e2',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-recipient-e2',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $sender = User::factory()->create();
        
        

        UserPlatform::query()->create([
            'user_id' => $sender->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-sender-e2',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        $this->getJson('/api/account/me', $this->baleHeaders('bale-recipient-e2'))->assertOk();
        $recipient->refresh();
        $this->assertSame(Platform::Bale, $recipient->active_platform);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'after switch',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders('bale-sender-e2'))->assertAccepted();

        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $message = ChatMessage::query()->where('body', 'after switch')->firstOrFail();

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($recipient->fresh(), $message);

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $request->url() === self::BALE_WEBHOOK_URL
                && ($body['external_user_id'] ?? null) === 'bale-recipient-e2'
                && ($body['event_type'] ?? null) === 'ChatMessageReceived';
        });
    }

    public function test_link_platform_via_web_then_same_user_id_for_both_messengers(): void
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Web,
            'external_user_id' => 'web-link-1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($user);

        $this->postJson('/api/account/link-platform', [
            'platform' => Platform::Telegram->value,
            'external_user_id' => 'tg-linked-99',
        ])->assertOk();

        $this->getJson('/api/account/me', $this->baleHeaders('bale-same-user'))
            ->assertOk();

        $baleUserId = UserPlatform::query()
            ->where('external_user_id', 'bale-same-user')
            ->value('user_id');

        $this->assertNotSame($user->id, $baleUserId);

        $this->postJson('/api/account/link-platform', [
            'platform' => Platform::Bale->value,
            'external_user_id' => 'bale-same-user',
        ])->assertOk();

        $this->assertSame(
            $user->id,
            UserPlatform::query()->where('external_user_id', 'bale-same-user')->value('user_id')
        );
        $this->assertSame(
            $user->id,
            UserPlatform::query()->where('external_user_id', 'tg-linked-99')->value('user_id')
        );
    }
}
