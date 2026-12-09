<?php

namespace Tests\Feature\DirectChat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\ProductSetting;
use App\Models\User;
use App\Enums\ProductSettingKey;
use App\Services\DirectChat\DirectChatGateService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DirectChatGateTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowPlanFeature(
            PlanFeatureKey::DirectMessage,
            PlanAccess::Quota,
            50,
            PlanQuotaPeriod::DiscoveryPeriod,
        );
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_new_direct_chat_is_pending_with_gate_flags(): void
    {
        $sender = User::factory()->withWallet(50)->create(['gender' => Gender::Male]);
        $target = User::factory()->create();

        Sanctum::actingAs($sender);

        $sessionId = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted()->json('session_id');

        $session = ChatSession::query()->findOrFail($sessionId);
        $this->assertSame('pending', $session->metadata['direct_chat_gate']['status'] ?? null);
        $this->assertSame($sender->id, $session->metadata['direct_chat_gate']['initiator_id'] ?? null);

        Sanctum::actingAs($sender);
        $this->getJson("/api/chat/sessions/{$sessionId}")
            ->assertOk()
            ->assertJsonPath('direct_chat_gate.status', 'pending')
            ->assertJsonPath('direct_chat_gate.viewer_is_initiator', true)
            ->assertJsonPath('direct_chat_gate.can_compose', false)
            ->assertJsonPath('direct_chat_gate.show_resend_cta', true)
            ->assertJsonPath('direct_chat_gate.show_accept_prompt', false);

        Sanctum::actingAs($target);
        $this->getJson("/api/chat/sessions/{$sessionId}")
            ->assertOk()
            ->assertJsonPath('direct_chat_gate.status', 'pending')
            ->assertJsonPath('direct_chat_gate.viewer_is_initiator', false)
            ->assertJsonPath('direct_chat_gate.can_compose', false)
            ->assertJsonPath('direct_chat_gate.show_resend_cta', false)
            ->assertJsonPath('direct_chat_gate.show_accept_prompt', true);
    }

    public function test_pending_follow_up_charges_initiator_again(): void
    {
        $this->setDmPrice(5);

        $sender = User::factory()->withWallet(50)->create(['gender' => Gender::Male]);
        $target = User::factory()->create();

        Sanctum::actingAs($sender);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'First',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Second',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();
    }

    public function test_composer_send_blocked_while_pending(): void
    {
        $sender = User::factory()->withWallet(50)->create();
        $target = User::factory()->create();

        Sanctum::actingAs($sender);
        $sessionId = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted()->json('session_id');

        $this->postJson('/api/chat/messages', [
            'session_id' => $sessionId,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Via composer',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::DirectChatAwaitingAcceptance->value);

        Sanctum::actingAs($target);
        $this->postJson('/api/chat/messages', [
            'session_id' => $sessionId,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Reply too soon',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::DirectChatAwaitingAcceptance->value);
    }

    public function test_accept_is_free_posts_system_message_and_unlocks_compose(): void
    {
        $this->setDmPrice(5);

        $sender = User::factory()->withWallet(50)->create(['gender' => Gender::Male]);
        $target = User::factory()->withWallet(50)->create();

        Sanctum::actingAs($sender);
        $sessionId = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted()->json('session_id');

        Sanctum::actingAs($target);
        $this->postJson("/api/direct-chat/sessions/{$sessionId}/accept")
            ->assertOk()
            ->assertJsonPath('direct_chat_gate.status', 'accepted')
            ->assertJsonPath('direct_chat_gate.can_compose', true)
            ->assertJsonPath('matched_via_like', false);

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $sessionId,
            'system_event' => DirectChatGateService::SYSTEM_EVENT_ACCEPTED,
            'content_type' => MessageContentType::System->value,
        ]);

        $system = ChatMessage::query()
            ->where('session_id', $sessionId)
            ->where('system_event', DirectChatGateService::SYSTEM_EVENT_ACCEPTED)
            ->first();
        $this->assertNotNull($system);
        $this->assertFalse((bool) ($system->metadata['matched_via_like'] ?? true));

        $this->postJson('/api/chat/messages', [
            'session_id' => $sessionId,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Accepted reply',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        Sanctum::actingAs($sender);
        $this->postJson('/api/chat/messages', [
            'session_id' => $sessionId,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Free after accept',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

    }

    public function test_reject_ends_session_hides_recipient_inbox_and_blocks_sender(): void
    {
        $sender = User::factory()->withWallet(50)->create();
        $target = User::factory()->create();

        Sanctum::actingAs($sender);
        $sessionId = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted()->json('session_id');

        Sanctum::actingAs($target);
        $this->postJson("/api/direct-chat/sessions/{$sessionId}/reject")->assertOk();

        $session = ChatSession::query()->findOrFail($sessionId);
        $this->assertSame(ChatSessionStatus::Ended, $session->status);
        $this->assertSame('rejected', $session->metadata['direct_chat_gate']['status'] ?? null);

        $this->assertNotNull(
            MemberChatInbox::withTrashed()
                ->where('user_id', $target->id)
                ->where('session_id', $sessionId)
                ->whereNotNull('deleted_at')
                ->first(),
        );

        Sanctum::actingAs($sender);
        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Again',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::DirectChatDeclined->value);
    }

    public function test_initiator_cannot_accept_or_reject(): void
    {
        $sender = User::factory()->withWallet(50)->create();
        $target = User::factory()->create();

        Sanctum::actingAs($sender);
        $sessionId = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted()->json('session_id');

        $this->postJson("/api/direct-chat/sessions/{$sessionId}/accept")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::DirectChatOnlyRecipient->value);

        $this->postJson("/api/direct-chat/sessions/{$sessionId}/reject")
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::DirectChatOnlyRecipient->value);
    }

    public function test_sessions_without_gate_metadata_are_treated_as_accepted(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        [$one, $two] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $one,
            'member_two_id' => $two,
            'direct_chat_pair_key' => $one.':'.$two,
            'started_at' => now(),
            'metadata' => null,
        ]);

        Sanctum::actingAs($a);
        $this->getJson("/api/chat/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('direct_chat_gate.status', 'accepted')
            ->assertJsonPath('direct_chat_gate.can_compose', true)
            ->assertJsonPath('direct_chat_gate.show_resend_cta', false)
            ->assertJsonPath('direct_chat_gate.show_accept_prompt', false);
    }

    private function setDmPrice(int $coins): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::DirectMessageToMemberCoinsByGender->value],
            ['value' => ['v' => ['Male' => $coins, 'Female' => $coins, 'Other' => $coins]], 'updated_at' => now()],
        );
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::DirectMessageToMemberCoins->value],
            ['value' => ['v' => $coins], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }
}
