<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\DirectChat\DirectMessageSessionResolver;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UnmatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    public function test_unmatch_ends_sessions_blocks_partner_deletes_actor_inbox_and_posts_system_message(): void
    {
        [$actor, $partner, $session] = $this->sessionWithInbox();

        Sanctum::actingAs($actor);
        $response = $this->postJson("/api/chat/sessions/{$session->id}/unmatch");

        $response->assertOk()
            ->assertJsonPath('session_id', $session->id)
            ->assertJsonPath('partner_user_id', $partner->id);

        $session->refresh();
        $this->assertSame(ChatSessionStatus::Ended, $session->status);
        $this->assertNotNull($session->ended_at);
        $this->assertNotNull($session->metadata['unmatched_at'] ?? null);
        $this->assertSame($actor->id, $session->metadata['unmatched_by'] ?? null);

        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $actor->id,
            'session_id' => $session->id,
        ]);
        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $partner->id,
            'session_id' => $session->id,
            'deleted_at' => null,
        ]);

        $this->assertDatabaseHas('member_blocks', [
            'blocker_id' => $actor->id,
            'blocked_user_id' => $partner->id,
        ]);

        $system = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('system_event', 'Unmatched')
            ->first();
        $this->assertNotNull($system);
        $this->assertSame(MessageContentType::System, $system->content_type);
        $this->assertStringContainsString('آن‌مچ', (string) $system->body);
    }

    public function test_unmatch_ends_all_shared_sessions_between_pair(): void
    {
        [$actor, $partner, $direct] = $this->sessionWithInbox();

        $random = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $actor->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        foreach ([$actor, $partner] as $user) {
            MemberChatInbox::query()->create([
                'user_id' => $user->id,
                'session_id' => $random->id,
                'product_line' => ChatProductLine::RandomMatch,
                'last_message_at' => now(),
                'partner_user_id' => $user->id === $actor->id ? $partner->id : $actor->id,
                'partner_display_name' => $user->id === $actor->id ? 'Bob' : 'Alice',
                'partner_visibility' => ProfileVisibility::Revealed,
                'is_active' => false,
                'unread_count' => 0,
            ]);
        }

        Sanctum::actingAs($actor);
        $this->postJson("/api/chat/sessions/{$direct->id}/unmatch")->assertOk();

        $this->assertSame(ChatSessionStatus::Ended, $direct->fresh()->status);
        $this->assertSame(ChatSessionStatus::Ended, $random->fresh()->status);
        $this->assertNotNull($random->fresh()->metadata['unmatched_at'] ?? null);
    }

    public function test_partner_cannot_send_after_unmatch(): void
    {
        [$actor, $partner, $session] = $this->sessionWithInbox();

        Sanctum::actingAs($actor);
        $this->postJson("/api/chat/sessions/{$session->id}/unmatch")->assertOk();

        Sanctum::actingAs($partner);
        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => 'Text',
            'body' => 'still here?',
            'client_message_id' => (string) Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ChatCannotSend->value);
    }

    public function test_direct_chat_resolver_refuses_to_reactivate_unmatched_session(): void
    {
        [$actor, $partner, $session] = $this->sessionWithInbox();

        Sanctum::actingAs($actor);
        $this->postJson("/api/chat/sessions/{$session->id}/unmatch")->assertOk();

        try {
            app(DirectMessageSessionResolver::class)->resolveOrCreateSession(
                $actor,
                $partner,
                chargeDirectMessage: false,
                requireDirectChatFeature: false,
            );
            $this->fail('Expected ChatUnmatched business rule.');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::ChatUnmatched->value, $e->errorCode);
        }

        // Block still present — they should not see each other.
        $this->assertTrue(
            MemberBlock::query()
                ->where('blocker_id', $actor->id)
                ->where('blocked_user_id', $partner->id)
                ->exists(),
        );
    }

    public function test_unmatch_twice_returns_already_unmatched(): void
    {
        [$actor, $partner, $session] = $this->sessionWithInbox();

        Sanctum::actingAs($actor);
        $this->postJson("/api/chat/sessions/{$session->id}/unmatch")->assertOk();

        // Re-create actor inbox so the second call can access the session path;
        // already_unmatched is checked before inbox delete.
        MemberChatInbox::withTrashed()
            ->where('user_id', $actor->id)
            ->where('session_id', $session->id)
            ->restore();

        $this->postJson("/api/chat/sessions/{$session->id}/unmatch")
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ChatAlreadyUnmatched->value);
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    private function sessionWithInbox(): array
    {
        $actor = User::factory()->create(['display_name' => 'Alice', 'onboarding_completed' => true]);
        $partner = User::factory()->create(['display_name' => 'Bob', 'onboarding_completed' => true]);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($actor->id, $partner->id),
            'member_two_id' => max($actor->id, $partner->id),
            'direct_chat_pair_key' => min($actor->id, $partner->id).':'.max($actor->id, $partner->id),
            'started_at' => now(),
            'last_message_at' => now(),
            'metadata' => ['matched_via_like' => true],
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $actor->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hello',
            'created_at' => now(),
        ]);

        foreach ([$actor, $partner] as $user) {
            MemberChatInbox::query()->create([
                'user_id' => $user->id,
                'session_id' => $session->id,
                'product_line' => ChatProductLine::DirectChat,
                'last_message_at' => now(),
                'partner_user_id' => $user->id === $actor->id ? $partner->id : $actor->id,
                'partner_display_name' => $user->id === $actor->id ? 'Bob' : 'Alice',
                'partner_visibility' => ProfileVisibility::Revealed,
                'is_active' => false,
                'unread_count' => 0,
            ]);
        }

        return [$actor, $partner, $session];
    }
}
