<?php

namespace Tests\Feature\Admin;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class AdminMemberInteractionTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_likes_sent_received_matched_and_summary(): void
    {
        $member = User::factory()->create(['display_name' => 'Member']);
        $likedByMember = User::factory()->create(['display_name' => 'Outbound']);
        $lockedLiker = User::factory()->create(['display_name' => 'Locked']);
        $paidUnlocker = User::factory()->create(['display_name' => 'Paid']);
        $matchPartner = User::factory()->create(['display_name' => 'Match']);

        MemberLike::query()->create([
            'liker_id' => $member->id,
            'liked_id' => $likedByMember->id,
        ]);

        MemberLike::query()->create([
            'liker_id' => $lockedLiker->id,
            'liked_id' => $member->id,
        ]);

        MemberLike::query()->create([
            'liker_id' => $paidUnlocker->id,
            'liked_id' => $member->id,
            'unlocked_at' => now()->subHour(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($member->id, $matchPartner->id),
            'member_two_id' => max($member->id, $matchPartner->id),
            'started_at' => now(),
        ]);

        MemberLike::query()->create([
            'liker_id' => $member->id,
            'liked_id' => $matchPartner->id,
            'unlocked_at' => now()->subMinutes(30),
            'matched_at' => now()->subMinutes(30),
            'chat_session_id' => $session->id,
        ]);

        MemberLike::query()->create([
            'liker_id' => $matchPartner->id,
            'liked_id' => $member->id,
            'unlocked_at' => now()->subMinutes(30),
            'matched_at' => now()->subMinutes(30),
            'chat_session_id' => $session->id,
        ]);

        $this->actingAsAdmin();

        $sent = $this->getJson("/api/admin/members/{$member->id}/likes?side=sent")
            ->assertOk()
            ->assertJsonPath('summary.sent', 2)
            ->assertJsonPath('summary.received', 3)
            ->assertJsonPath('summary.received_locked', 1)
            ->assertJsonPath('summary.received_unlocked', 2)
            ->assertJsonPath('summary.received_unlocked_paid', 2)
            ->assertJsonPath('summary.matched', 1);

        $sentIds = collect($sent->json('data'))->pluck('counterparty.id')->all();
        $this->assertContains($likedByMember->id, $sentIds);
        $this->assertContains($matchPartner->id, $sentIds);
        $this->assertSame('sent', $sent->json('data.0.direction'));

        $received = $this->getJson("/api/admin/members/{$member->id}/likes?side=received")
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $receivedById = collect($received->json('data'))->keyBy('counterparty.id');
        $this->assertFalse($receivedById[$lockedLiker->id]['unlocked']);
        $this->assertNull($receivedById[$lockedLiker->id]['unlock_kind']);
        $this->assertTrue($receivedById[$paidUnlocker->id]['unlocked']);
        $this->assertSame('unlocked', $receivedById[$paidUnlocker->id]['unlock_kind']);
        $this->assertTrue($receivedById[$matchPartner->id]['unlocked']);
        $this->assertSame('free_match', $receivedById[$matchPartner->id]['unlock_kind']);
        $this->assertTrue($receivedById[$matchPartner->id]['matched']);

        $matched = $this->getJson("/api/admin/members/{$member->id}/likes?side=matched")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.counterparty.id', $matchPartner->id)
            ->assertJsonPath('data.0.matched', true)
            ->assertJsonPath('data.0.chat_session_id', $session->id)
            ->assertJsonPath('data.0.unlock_kind', 'free_match');
    }

    public function test_likes_reject_invalid_side(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/likes?side=incoming")
            ->assertStatus(422);
    }

    public function test_session_messages_include_deleted_and_admin_sees_timed_media_url(): void
    {
        $member = User::factory()->create();
        $partner = User::factory()->create();
        $admin = $this->actingAsAdmin();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $member->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::DirectChat,
            'partner_user_id' => $partner->id,
            'partner_display_name' => $partner->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'is_active' => true,
            'unread_count' => 0,
        ]);

        $kept = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hello',
            'created_at' => now(),
        ]);

        $deleted = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $partner->id,
            'content_type' => MessageContentType::Text,
            'body' => 'gone',
            'created_at' => now(),
        ]);
        $deleted->delete();

        $timed = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $partner->id,
            'content_type' => MessageContentType::Media,
            'media_ref' => 'chat_media/timed-test.jpg',
            'media_kind' => MediaKind::Image,
            'media_view_mode' => MediaViewMode::ViewOnce,
            'created_at' => now(),
        ]);
        Storage::disk('local')->put('chat_media/timed-test.jpg', 'fake-image');

        $response = $this->getJson("/api/admin/members/{$member->id}/sessions/{$session->id}/messages")
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains($kept->id, $ids);
        $this->assertContains($deleted->id, $ids);
        $this->assertContains($timed->id, $ids);

        $deletedRow = collect($response->json('data'))->firstWhere('id', $deleted->id);
        $this->assertNotNull($deletedRow['deleted_at']);

        $timedRow = collect($response->json('data'))->firstWhere('id', $timed->id);
        $this->assertNotNull($timedRow['media_url']);
        $this->assertSame('available', $timedRow['media_state']);
        $this->assertTrue($admin->is_admin);
    }

    public function test_session_messages_reject_unrelated_session(): void
    {
        $member = User::factory()->create();
        $otherA = User::factory()->create();
        $otherB = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $otherA->id,
            'member_two_id' => $otherB->id,
            'started_at' => now(),
        ]);

        $this->actingAsAdmin();

        $this->getJson("/api/admin/members/{$member->id}/sessions/{$session->id}/messages")
            ->assertStatus(422);
    }
}
