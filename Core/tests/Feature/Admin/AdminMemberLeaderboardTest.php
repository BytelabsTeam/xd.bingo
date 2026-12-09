<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\User;
use App\Services\Admin\AdminMemberLeaderboardService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

class AdminMemberLeaderboardTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_requires_admin(): void
    {
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/analytics/members/leaderboard')->assertForbidden();
        $this->postJson('/api/admin/analytics/members/leaderboard/refresh')->assertForbidden();
    }

    public function test_returns_expected_json_shape_and_weights(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/analytics/members/leaderboard')
            ->assertOk()
            ->assertJsonPath('meta.range', 'last_7d')
            ->assertJsonPath('meta.timezone', 'Asia/Tehran')
            ->assertJsonPath('meta.ttl_seconds', 300)
            ->assertJsonPath('weights.messages_sent', 10)
            ->assertJsonPath('weights.messages_received', 6)
            ->assertJsonPath('weights.matches', 5)
            ->assertJsonPath('weights.likes_given', 1)
            ->assertJsonPath('weights.likes_received', 2)
            ->assertJsonStructure([
                'meta' => ['range', 'timezone', 'generated_at', 'cached_at', 'expires_at', 'ttl_seconds'],
                'weights',
                'entries',
            ]);
    }

    public function test_message_heavy_user_ranks_above_like_heavy_user(): void
    {
        $chatter = User::factory()->create(['is_admin' => false, 'display_name' => 'Chatter']);
        $liker = User::factory()->create(['is_admin' => false, 'display_name' => 'Liker']);
        $partner = User::factory()->create(['is_admin' => false]);

        $this->seedDirectChat($chatter, $partner, messagesFromA: 5, messagesFromB: 0);
        for ($i = 0; $i < 20; $i++) {
            MemberLike::query()->create([
                'liker_id' => $liker->id,
                'liked_id' => User::factory()->create(['is_admin' => false])->id,
                'created_at' => now(),
            ]);
        }

        $this->actingAsAdmin();

        $entries = $this->getJson('/api/admin/analytics/members/leaderboard?range=last_7d')
            ->assertOk()
            ->json('entries');

        $this->assertGreaterThanOrEqual(2, count($entries));
        $this->assertSame($chatter->id, $entries[0]['member']['id']);
        $this->assertSame(50, $entries[0]['score']); // 5 * 10
        $this->assertSame('messages_sent', $entries[0]['primary_signal']);

        $likerEntry = collect($entries)->firstWhere('member.id', $liker->id);
        $this->assertNotNull($likerEntry);
        $this->assertSame(20, $likerEntry['score']); // 20 * 1
    }

    public function test_excludes_admins_suspended_and_deleted_members(): void
    {
        $active = User::factory()->create(['is_admin' => false, 'display_name' => 'Active']);
        $adminUser = User::factory()->create(['is_admin' => true, 'display_name' => 'AdminMember']);
        $suspended = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Suspended,
            'display_name' => 'Suspended',
        ]);
        $deleted = User::factory()->create([
            'is_admin' => false,
            'account_status' => AccountStatus::Deleted,
            'deleted_at' => now(),
            'display_name' => 'Deleted',
        ]);
        $partner = User::factory()->create(['is_admin' => false]);

        foreach ([$active, $adminUser, $suspended, $deleted] as $user) {
            $this->seedDirectChat($user, $partner, messagesFromA: 3, messagesFromB: 0);
        }

        $this->actingAsAdmin();

        $ids = collect(
            $this->getJson('/api/admin/analytics/members/leaderboard')->assertOk()->json('entries')
        )->pluck('member.id')->all();

        $this->assertContains($active->id, $ids);
        $this->assertNotContains($adminUser->id, $ids);
        $this->assertNotContains($suspended->id, $ids);
        $this->assertNotContains($deleted->id, $ids);
    }

    public function test_excludes_system_and_support_messages(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $partner = User::factory()->create(['is_admin' => false]);
        $supportAgent = User::factory()->create(['is_admin' => false]);

        $product = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);
        MemberChatInbox::query()->create([
            'user_id' => $member->id,
            'session_id' => $product->id,
            'product_line' => ChatProductLine::DirectChat,
            'partner_user_id' => $partner->id,
            'partner_display_name' => $partner->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'is_active' => true,
            'unread_count' => 0,
        ]);
        ChatMessage::query()->create([
            'session_id' => $product->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::Text,
            'body' => 'real',
            'created_at' => now(),
        ]);
        ChatMessage::query()->create([
            'session_id' => $product->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::System,
            'body' => 'sys',
            'created_at' => now(),
        ]);

        $support = ChatSession::query()->create([
            'product_line' => ChatProductLine::Support,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => $supportAgent->id,
            'started_at' => now(),
        ]);
        MemberChatInbox::query()->create([
            'user_id' => $member->id,
            'session_id' => $support->id,
            'product_line' => ChatProductLine::Support,
            'partner_user_id' => $supportAgent->id,
            'partner_display_name' => $supportAgent->display_name,
            'partner_visibility' => ProfileVisibility::Revealed,
            'is_active' => true,
            'unread_count' => 0,
        ]);
        ChatMessage::query()->create([
            'session_id' => $support->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::Text,
            'body' => 'help',
            'created_at' => now(),
        ]);

        $this->actingAsAdmin();

        $entry = collect(
            $this->getJson('/api/admin/analytics/members/leaderboard')->assertOk()->json('entries')
        )->firstWhere('member.id', $member->id);

        $this->assertNotNull($entry);
        $this->assertSame(1, $entry['metrics']['messages_sent']);
        $this->assertSame(10, $entry['score']);
    }

    public function test_today_range_uses_tehran_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-15 10:00:00', 'Asia/Tehran')->utc());

        $member = User::factory()->create(['is_admin' => false]);
        $partner = User::factory()->create(['is_admin' => false]);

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

        // Yesterday Tehran evening — should not count for "today"
        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::Text,
            'body' => 'old',
            'created_at' => Carbon::parse('2026-08-14 23:30:00', 'Asia/Tehran')->utc(),
        ]);

        // Today Tehran morning
        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $member->id,
            'content_type' => MessageContentType::Text,
            'body' => 'new',
            'created_at' => Carbon::parse('2026-08-15 01:00:00', 'Asia/Tehran')->utc(),
        ]);

        $this->actingAsAdmin();

        $entry = collect(
            $this->getJson('/api/admin/analytics/members/leaderboard?range=today')->assertOk()->json('entries')
        )->firstWhere('member.id', $member->id);

        $this->assertNotNull($entry);
        $this->assertSame(1, $entry['metrics']['messages_sent']);

        Carbon::setTestNow();
    }

    public function test_includes_received_messages_likes_and_matches(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $partner = User::factory()->create(['is_admin' => false]);

        $this->seedDirectChat($member, $partner, messagesFromA: 1, messagesFromB: 2);

        MemberLike::query()->create([
            'liker_id' => $member->id,
            'liked_id' => $partner->id,
            'matched_at' => now(),
            'created_at' => now(),
        ]);
        MemberLike::query()->create([
            'liker_id' => $partner->id,
            'liked_id' => $member->id,
            'matched_at' => now(),
            'created_at' => now(),
        ]);

        MemberMatchHistory::query()->create([
            'user_a_id' => $member->id,
            'user_b_id' => $partner->id,
            'matched_at' => now(),
        ]);

        $this->actingAsAdmin();

        $entry = collect(
            $this->getJson('/api/admin/analytics/members/leaderboard')->assertOk()->json('entries')
        )->firstWhere('member.id', $member->id);

        $this->assertNotNull($entry);
        $this->assertSame(1, $entry['metrics']['messages_sent']);
        $this->assertSame(2, $entry['metrics']['messages_received']);
        $this->assertSame(1, $entry['metrics']['likes_given']);
        $this->assertSame(1, $entry['metrics']['likes_received']);
        $this->assertSame(2, $entry['metrics']['matches']); // 1 random + 1 like match
        $this->assertSame(
            1 * 10 + 2 * 6 + 2 * 5 + 1 * 1 + 1 * 2,
            $entry['score'],
        );
    }

    public function test_cache_and_refresh(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $partner = User::factory()->create(['is_admin' => false]);
        $this->seedDirectChat($member, $partner, messagesFromA: 1, messagesFromB: 0);

        $this->actingAsAdmin();

        Carbon::setTestNow(Carbon::parse('2026-08-15 12:00:00'));
        Cache::flush();

        $first = $this->getJson('/api/admin/analytics/members/leaderboard?range=last_7d')
            ->assertOk()
            ->json('meta.generated_at');

        Carbon::setTestNow(Carbon::parse('2026-08-15 12:00:30'));

        $cached = $this->getJson('/api/admin/analytics/members/leaderboard?range=last_7d')
            ->assertOk()
            ->json('meta.generated_at');
        $this->assertSame($first, $cached);

        $refreshed = $this->postJson('/api/admin/analytics/members/leaderboard/refresh', [
            'range' => 'last_7d',
        ])->assertOk()->json('meta.generated_at');

        $this->assertNotSame($first, $refreshed);

        Carbon::setTestNow();
    }

    public function test_limits_to_fifty_entries(): void
    {
        $partner = User::factory()->create(['is_admin' => false]);
        for ($i = 0; $i < 55; $i++) {
            $user = User::factory()->create(['is_admin' => false]);
            MemberLike::query()->create([
                'liker_id' => $user->id,
                'liked_id' => $partner->id,
                'created_at' => now(),
            ]);
        }

        $this->actingAsAdmin();

        $entries = $this->getJson('/api/admin/analytics/members/leaderboard')->assertOk()->json('entries');
        $this->assertCount(50, $entries);
        $this->assertSame(1, $entries[0]['rank']);
        $this->assertSame(50, $entries[49]['rank']);
    }

    public function test_warm_command_fills_all_ranges(): void
    {
        $this->artisan('admin:warm-member-leaderboard')->assertSuccessful();

        foreach (AdminMemberLeaderboardService::RANGES as $range) {
            $this->assertTrue(
                Cache::has(AdminMemberLeaderboardService::CACHE_KEY_PREFIX.':'.$range),
            );
        }
    }

    private function seedDirectChat(User $a, User $b, int $messagesFromA, int $messagesFromB): void
    {
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $a->id,
            'member_two_id' => $b->id,
            'started_at' => now(),
        ]);

        foreach ([$a, $b] as $user) {
            $partner = $user->id === $a->id ? $b : $a;
            MemberChatInbox::query()->create([
                'user_id' => $user->id,
                'session_id' => $session->id,
                'product_line' => ChatProductLine::DirectChat,
                'partner_user_id' => $partner->id,
                'partner_display_name' => $partner->display_name,
                'partner_visibility' => ProfileVisibility::Revealed,
                'is_active' => true,
                'unread_count' => 0,
            ]);
        }

        for ($i = 0; $i < $messagesFromA; $i++) {
            ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $a->id,
                'content_type' => MessageContentType::Text,
                'body' => "a-{$i}",
                'created_at' => now(),
            ]);
        }

        for ($i = 0; $i < $messagesFromB; $i++) {
            ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $b->id,
                'content_type' => MessageContentType::Text,
                'body' => "b-{$i}",
                'created_at' => now(),
            ]);
        }
    }
}
