<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_sessions_empty_when_no_messages(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_inbox_after_random_match_message_sorted_by_last_message_at(): void
    {
        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create(['display_name' => 'Bob']);
        $userC = User::factory()->create(['display_name' => 'Carol']);
        
        
        

        $older = $this->createSessionWithMessage($userA, $userB, ChatProductLine::RandomMatch, 'Older', now()->subHour(), false);
        $newer = $this->createSessionWithMessage($userA, $userC, ChatProductLine::RandomMatch, 'Newer', now(), false);

        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/chat/sessions')->assertOk();
        $ids = collect($response->json('data'))->pluck('session_id')->all();

        $this->assertSame([$newer->id, $older->id], $ids);
    }

    public function test_anonymous_inbox_shows_alias_recipient_outbox_shows_recipient_name(): void
    {
        $owner = User::factory()->create(['display_name' => 'Link Owner']);
        $sender = User::factory()->create(['display_name' => 'Link Sender']);
        app(ProfileService::class)->ensureAnonymousLinkSlug($owner);

        Sanctum::actingAs($sender);

        $this->postJson('/api/anonymous-link/send', [
            'slug' => $owner->fresh()->anonymous_link_slug,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hi owner',
        ])->assertCreated();

        $sessionId = ChatSession::query()->where('recipient_id', $owner->id)->value('id');

        Sanctum::actingAs($sender);
        $outbox = $this->getJson('/api/chat/sessions')->assertOk()->json('data.0');
        $this->assertSame('Link Owner', $outbox['partner']['display_name']);
        $this->assertSame(ProfileVisibility::Revealed->value, $outbox['partner']['visibility']);

        Sanctum::actingAs($owner);
        $inbox = $this->getJson('/api/chat/sessions')->assertOk()->json('data.0');
        $this->assertSame(ProfileVisibility::Anonymous->value, $inbox['partner']['visibility']);
        $this->assertNotSame('Link Sender', $inbox['partner']['display_name']);
        $this->assertSame($sessionId, $inbox['session_id']);
    }

    public function test_direct_request_message_appears_with_revealed_partner(): void
    {
        $sender = User::factory()->create(['display_name' => 'Sender']);
        $recipient = User::factory()->create(['display_name' => 'Recipient']);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $recipient->id,
            'member_two_id' => $sender->id,
            'initiator_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'request_status' => \App\Enums\ChatRequestStatus::Accepted,
            'started_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Direct hello',
            'created_at' => now(),
        ]);
        $session->update(['last_message_at' => now()]);

        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session->fresh());

        Sanctum::actingAs($recipient);

        $row = $this->getJson('/api/chat/sessions')->assertOk()->json('data.0');
        $this->assertSame('Sender', $row['partner']['display_name']);
        $this->assertSame(ProfileVisibility::Revealed->value, $row['partner']['visibility']);
        $this->assertSame(ChatProductLine::DirectRequest->value, $row['product_line']);
    }

    public function test_revealed_inbox_partner_includes_avatar_url_and_gender(): void
    {
        $recipient = User::factory()->create(['display_name' => 'Recipient']);
        $sender = User::factory()->create([
            'display_name' => 'Sender',
            'gender' => Gender::Female,
            'avatar_path' => 'avatars/sender.jpg',
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $recipient->id,
            'member_two_id' => $sender->id,
            'initiator_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'request_status' => \App\Enums\ChatRequestStatus::Accepted,
            'started_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Direct hello',
            'created_at' => now(),
        ]);
        $session->update(['last_message_at' => now()]);

        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session->fresh());

        Sanctum::actingAs($recipient);

        $row = $this->getJson('/api/chat/sessions')->assertOk()->json('data.0');
        $this->assertSame(ProfileVisibility::Revealed->value, $row['partner']['visibility']);
        $this->assertSame(Gender::Female->value, $row['partner']['gender']);
        $this->assertSame(asset('storage/avatars/sender.jpg'), $row['partner']['avatar_url']);
    }

    public function test_anonymous_inbox_partner_omits_avatar_url_but_includes_gender(): void
    {
        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create([
            'display_name' => 'Bob',
            'gender' => Gender::Male,
            'avatar_path' => 'avatars/bob.jpg',
        ]);
        
        

        $this->createSessionWithMessage($userA, $userB, ChatProductLine::RandomMatch, 'Hi', now(), false);

        Sanctum::actingAs($userA);

        $row = $this->getJson('/api/chat/sessions')->assertOk()->json('data.0');
        $this->assertSame(ProfileVisibility::Anonymous->value, $row['partner']['visibility']);
        $this->assertSame(Gender::Male->value, $row['partner']['gender']);
        $this->assertNull($row['partner']['avatar_url']);
    }

    public function test_non_participant_cannot_list_other_users_inbox_rows(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->createSessionWithMessage($userA, $userB, ChatProductLine::RandomMatch, 'Secret', now());

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_inbox_exposes_authoritative_session_status_and_ended_at(): void
    {
        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create(['display_name' => 'Bob']);
        $userC = User::factory()->create(['display_name' => 'Carol']);

        $active = $this->createSessionWithMessage(
            $userA,
            $userB,
            ChatProductLine::DirectChat,
            'Live',
            now(),
            status: ChatSessionStatus::Active,
        );
        $endedAt = now()->subMinute();
        $ended = $this->createSessionWithMessage(
            $userA,
            $userC,
            ChatProductLine::DirectChat,
            'Done',
            now()->subHour(),
            status: ChatSessionStatus::Ended,
            endedAt: $endedAt,
        );

        Sanctum::actingAs($userA);

        $rows = collect($this->getJson('/api/chat/sessions')->assertOk()->json('data'))
            ->keyBy('session_id');

        $this->assertSame(ChatSessionStatus::Active->value, $rows[$active->id]['status']);
        $this->assertNull($rows[$active->id]['ended_at']);

        $this->assertSame(ChatSessionStatus::Ended->value, $rows[$ended->id]['status']);
        $this->assertNotNull($rows[$ended->id]['ended_at']);
    }

    private function createSessionWithMessage(
        User $memberOne,
        User $memberTwo,
        ChatProductLine $line,
        string $body,
        \DateTimeInterface $at,
        bool $ensureWallets = true,
        ChatSessionStatus $status = ChatSessionStatus::Ended,
        ?\DateTimeInterface $endedAt = null,
    ): ChatSession {
        if ($ensureWallets) {
            
            
        }

        $session = ChatSession::query()->create([
            'product_line' => $line,
            'status' => $status,
            'member_one_id' => $memberOne->id,
            'member_two_id' => $memberTwo->id,
            'started_at' => $at,
            'last_message_at' => $at,
            'ended_at' => $status === ChatSessionStatus::Ended
                ? ($endedAt ?? $at)
                : null,
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $memberOne->id,
            'content_type' => MessageContentType::Text,
            'body' => $body,
            'created_at' => $at,
        ]);

        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session, $message);

        return $session;
    }
}
