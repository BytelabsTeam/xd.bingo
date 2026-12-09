<?php

namespace Tests\Feature\DirectChat;

use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DirectChatFlowTest extends TestCase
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
    }


    public function test_send_creates_active_session_and_message(): void
    {
        $sender = User::factory()->create();
        $target = User::factory()->create();
        $this->seedWallets($sender, $target);

        Sanctum::actingAs($sender);

        $response = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello there',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $sessionId = $response->json('session_id');
        $this->assertNotNull($sessionId);

        $session = ChatSession::query()->findOrFail($sessionId);
        $this->assertSame(ChatProductLine::DirectChat, $session->product_line);
        $this->assertSame(ChatSessionStatus::Active, $session->status);
        $this->assertSame('pending', $session->metadata['direct_chat_gate']['status'] ?? null);
        $this->assertSame($sender->id, $session->metadata['direct_chat_gate']['initiator_id'] ?? null);

        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $sender->id,
            'session_id' => $session->id,
        ]);
        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $target->id,
            'session_id' => $session->id,
        ]);
    }

    public function test_second_message_reuses_same_session(): void
    {
        $sender = User::factory()->create();
        $target = User::factory()->create();
        $this->seedWallets($sender, $target);

        Sanctum::actingAs($sender);

        $first = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'First',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $second = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Second',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->assertSame($first->json('session_id'), $second->json('session_id'));
        $this->assertSame(1, ChatSession::query()->directChat()->count());
    }

    public function test_cannot_message_self(): void
    {
        $sender = User::factory()->create();
        Sanctum::actingAs($sender);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $sender->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hi',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();
    }

    public function test_blocked_target_is_rejected(): void
    {
        $sender = User::factory()->create();
        $target = User::factory()->create();

        MemberBlock::query()->create([
            'blocker_id' => $target->id,
            'blocked_user_id' => $sender->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($sender);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hi',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertUnprocessable();
    }

    public function test_sender_with_existing_random_match_can_direct_message_another_user(): void
    {
        $sender = User::factory()->create();
        $busyPartner = User::factory()->create();
        $target = User::factory()->create();
        $this->seedWallets($sender, $busyPartner, $target);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $busyPartner->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($sender);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hi',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->assertSame(1, ChatSession::query()->directChat()->count());
    }

    public function test_session_appears_in_unified_inbox_with_revealed_partner(): void
    {
        $sender = User::factory()->create(['display_name' => 'Sender Name']);
        $target = User::factory()->create(['display_name' => 'Target Name']);
        $this->seedWallets($sender, $target);

        Sanctum::actingAs($sender);

        $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $inbox = $this->getJson('/api/chat/sessions')->assertOk();
        $items = $inbox->json('data');
        $this->assertNotEmpty($items);

        $item = collect($items)->first();
        $this->assertSame(ChatProductLine::DirectChat->value, $item['product_line']);
        $this->assertSame(ProfileVisibility::Revealed->value, $item['partner']['visibility']);
        $this->assertSame('Target Name', $item['partner']['display_name']);

        $row = MemberChatInbox::query()
            ->where('user_id', $sender->id)
            ->where('product_line', ChatProductLine::DirectChat)
            ->first();

        $this->assertNotNull($row);
    }

    private function seedWallets(User ...$users): void
    {
        foreach ($users as $user) {
            
        }
    }
}
