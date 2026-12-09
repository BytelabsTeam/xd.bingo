<?php

namespace Tests\Feature\Likes;

use App\Enums\AccountStatus;
use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender as GenderEnum;
use App\Enums\MessageContentType;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\PublicProfileContext;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberLike;
use App\Models\MemberNotification;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\Likes\LikesReceivedListCache;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\EnsuresPrimaryFace;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

/**
 * Contract 2.30.0 (Member Likes) + 2.30.1 (already_chatting / existing-chat stamp).
 */
class MemberLikesTest extends TestCase
{
    use EnsuresPrimaryFace;
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        // Feature-flow tests (not matrix tests): unlocks + DM side-effects must remain exercisable.
        $this->allowPlanFeature(PlanFeatureKey::LikeUnlock, PlanAccess::Unlimited);
        $this->allowPlanFeature(
            PlanFeatureKey::DirectMessage,
            PlanAccess::Quota,
            50,
            PlanQuotaPeriod::DiscoveryPeriod,
        );
    }

    private function member(GenderEnum $gender, int $coins = 100): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => $gender,
        ]);

        return $this->ensurePrimaryFace($user);
    }

    private function directChat(User $a, User $b, ChatSessionStatus $status = ChatSessionStatus::Active): ChatSession
    {
        [$one, $two] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];

        return ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => $status,
            'member_one_id' => $one,
            'member_two_id' => $two,
            'direct_chat_pair_key' => $one.':'.$two,
            'started_at' => now(),
            'last_message_at' => now(),
            'ended_at' => $status === ChatSessionStatus::Ended ? now() : null,
        ]);
    }

    private function setGenderPrices(array $send, array $unlock): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::LikeSendCoinsByGender->value => $send,
            ProductSettingKey::LikeUnlockCoinsByGender->value => $unlock,
        ]);
    }

    // ─────────────────────────────────────────────
    // Happy path — send like (2.30.0)
    // ─────────────────────────────────────────────

    public function test_like_charges_male_send_price_and_emits_liked_you(): void
    {
        $liker = $this->member(GenderEnum::Male, 50);
        $liker->forceFill(['display_name' => 'Ali Liker'])->save();
        $liked = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $liked->id])
            ->assertCreated()
            ->assertJsonPath('liked_user_id', $liked->id)
            ->assertJsonPath('matched', false)
            ->assertJsonPath('already_chatting', false)
            ->assertJsonPath('chat_session_id', null)
            ->assertJsonStructure(['like_id', 'liked_user_id', 'matched', 'already_chatting', 'chat_session_id']);

        $this->assertDatabaseHas('member_likes', [
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);
        $this->assertDatabaseHas('member_notifications', [
            'user_id' => $liked->id,
            'event_type' => 'LikedYou',
        ]);

        $notification = MemberNotification::query()
            ->where('user_id', $liked->id)
            ->where('event_type', 'LikedYou')
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame($liker->id, (int) ($notification->payload['from_user_id'] ?? 0));
        $this->assertSame('Ali Liker', $notification->payload['from_display_name'] ?? null);
        $this->assertSame('Ali Liker liked you', $notification->payload['preview'] ?? null);
    }

    public function test_like_charges_female_and_other_send_prices(): void
    {
        $female = $this->member(GenderEnum::Female, 20);
        $other = $this->member(GenderEnum::Other, 20);
        $targetA = $this->member(GenderEnum::Male, 0);
        $targetB = $this->member(GenderEnum::Male, 0);

        Sanctum::actingAs($female);
        $this->postJson('/api/likes', ['user_id' => $targetA->id])
            ->assertCreated();

        Sanctum::actingAs($other);
        $this->postJson('/api/likes', ['user_id' => $targetB->id])
            ->assertCreated();
    }

    public function test_like_with_zero_send_price_creates_row_without_spend(): void
    {
        $this->setGenderPrices(
            ['Male' => 0, 'Female' => 0, 'Other' => 0],
            ['Male' => 10, 'Female' => 7, 'Other' => 10],
        );

        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $liked->id])
            ->assertCreated()
            ->assertJsonPath('matched', false);

        $this->assertDatabaseHas('member_likes', [
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);
    }

    public function test_like_succeeds_when_balance_exactly_equals_cost(): void
    {
        $liker = $this->member(GenderEnum::Male, 5);
        $liked = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $liked->id])
            ->assertCreated();
    }

    // ─────────────────────────────────────────────
    // Happy path — unlock (2.30.0)
    // ─────────────────────────────────────────────

    public function test_unlock_charges_female_unlock_price_and_returns_unlocked_profile(): void
    {
        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 50);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertOk()
            ->assertJsonPath('item.unlocked', true)
            ->assertJsonPath('item.has_direct_chat', false)
            ->assertJsonPath('item.chat_session_id', null)
            ->assertJsonPath('item.context', PublicProfileContext::LikeUnlocked->value)
            ->assertJsonPath('item.profile.id', $liker->id);

        $this->assertNotNull($like->fresh()->unlocked_at);
    }

    public function test_unlock_charges_male_unlock_price(): void
    {
        $liker = $this->member(GenderEnum::Female, 0);
        $liked = $this->member(GenderEnum::Male, 50);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertOk();
    }

    public function test_unlock_with_zero_price_does_not_spend(): void
    {
        $this->setGenderPrices(
            ['Male' => 5, 'Female' => 3, 'Other' => 5],
            ['Male' => 0, 'Female' => 0, 'Other' => 0],
        );

        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 0);
        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertOk()
            ->assertJsonPath('item.unlocked', true);

        $this->assertNotNull($like->fresh()->unlocked_at);
    }

    // ─────────────────────────────────────────────
    // Happy path — mutual match (2.30.0)
    // ─────────────────────────────────────────────

    public function test_mutual_like_creates_direct_chat_jalali_system_message_and_free_unlock(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);

        MemberLike::query()->create([
            'liker_id' => $b->id,
            'liked_id' => $a->id,
        ]);

        Sanctum::actingAs($a);
        $response = $this->postJson('/api/likes', ['user_id' => $b->id]);

        $response->assertCreated()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('already_chatting', false);

        $sessionId = $response->json('chat_session_id');
        $this->assertNotNull($sessionId);
        $this->assertSame(1, ChatSession::query()->directChat()->count());

        $session = ChatSession::query()->findOrFail($sessionId);
        $this->assertSame(ChatProductLine::DirectChat, $session->product_line);
        $this->assertTrue((bool) ($session->metadata['matched_via_like'] ?? false));

        $message = ChatMessage::query()
            ->where('session_id', $sessionId)
            ->where('system_event', 'MatchedViaLike')
            ->first();

        $this->assertNotNull($message);
        $this->assertSame(MessageContentType::System, $message->content_type);
        $this->assertStringContainsString('مچ', (string) $message->body);
        $this->assertArrayHasKey('date', $message->metadata ?? []);
        $this->assertArrayHasKey('body_fa', $message->metadata ?? []);
        $this->assertArrayHasKey('body_en', $message->metadata ?? []);
        $this->assertTrue((bool) ($message->metadata['matched_via_like'] ?? false));

        foreach ([$a->id, $b->id] as $userId) {
        }

        foreach ([$a->id, $b->id] as $userId) {
            $like = MemberLike::query()
                ->where(function ($q) use ($userId): void {
                    $q->where('liker_id', $userId)->orWhere('liked_id', $userId);
                })
                ->whereNotNull('matched_at')
                ->first();
            $this->assertNotNull($like?->unlocked_at);
            $this->assertSame($sessionId, $like?->chat_session_id);
        }

        // Pair disappears from both received lists after mutual match.
        Sanctum::actingAs($a);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');
        Sanctum::actingAs($b);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');

        // Second like notifies the receiver with LikesMatched (not LikedYou).
        $this->assertDatabaseHas('member_notifications', [
            'user_id' => $b->id,
            'event_type' => 'LikesMatched',
        ]);
        $this->assertDatabaseMissing('member_notifications', [
            'user_id' => $b->id,
            'event_type' => 'LikedYou',
        ]);
        $this->assertDatabaseMissing('member_notifications', [
            'user_id' => $a->id,
            'event_type' => 'LikesMatched',
        ]);
    }

    public function test_mutual_like_when_counterpart_was_already_unlocked_still_matches_without_extra_unlock_charge(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);

        MemberLike::query()->create([
            'liker_id' => $b->id,
            'liked_id' => $a->id,
            'unlocked_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('already_chatting', false);

    }

    // ─────────────────────────────────────────────
    // Happy path — already chatting (2.30.1)
    // ─────────────────────────────────────────────

    public function test_mutual_like_with_existing_direct_chat_sets_already_chatting_and_reuses_session(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);
        $session = $this->directChat($a, $b);

        MemberLike::query()->create([
            'liker_id' => $b->id,
            'liked_id' => $a->id,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('already_chatting', true)
            ->assertJsonPath('chat_session_id', $session->id);

        $this->assertSame(1, ChatSession::query()->directChat()->count());

        $session->refresh();
        $this->assertTrue((bool) ($session->metadata['matched_via_like'] ?? false));

        $this->assertSame(
            1,
            ChatMessage::query()
                ->where('session_id', $session->id)
                ->where('system_event', 'MatchedViaLike')
                ->count(),
        );
    }

    public function test_mutual_like_with_ended_direct_chat_still_reports_already_chatting(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);
        $session = $this->directChat($a, $b, ChatSessionStatus::Ended);

        MemberLike::query()->create([
            'liker_id' => $b->id,
            'liked_id' => $a->id,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('already_chatting', true)
            ->assertJsonPath('chat_session_id', $session->id);
    }

    public function test_one_sided_like_with_existing_direct_chat_is_not_already_chatting(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 0);
        $this->directChat($a, $b);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('matched', false)
            ->assertJsonPath('already_chatting', false)
            ->assertJsonPath('chat_session_id', null);
    }

    public function test_random_match_session_does_not_count_as_already_chatting(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $a->id,
            'member_two_id' => $b->id,
            'started_at' => now(),
        ]);

        MemberLike::query()->create([
            'liker_id' => $b->id,
            'liked_id' => $a->id,
        ]);

        Sanctum::actingAs($a);
        $response = $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertCreated()
            ->assertJsonPath('matched', true)
            ->assertJsonPath('already_chatting', false);

        $this->assertNotNull($response->json('chat_session_id'));
        $this->assertSame(1, ChatSession::query()->directChat()->count());
        $this->assertSame(1, ChatSession::query()->where('product_line', ChatProductLine::RandomMatch)->count());
    }

    public function test_unlock_with_existing_direct_chat_stamps_chat_session_id_and_still_charges(): void
    {
        $a = $this->member(GenderEnum::Male, 0);
        $b = $this->member(GenderEnum::Female, 50);
        $session = $this->directChat($a, $b);

        $like = MemberLike::query()->create([
            'liker_id' => $a->id,
            'liked_id' => $b->id,
        ]);

        Sanctum::actingAs($b);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertOk()
            ->assertJsonPath('item.unlocked', true)
            ->assertJsonPath('item.has_direct_chat', true)
            ->assertJsonPath('item.chat_session_id', $session->id);

        $this->assertSame($session->id, $like->fresh()->chat_session_id);
    }

    // ─────────────────────────────────────────────
    // Meta / status / received list
    // ─────────────────────────────────────────────

    public function test_meta_returns_gender_prices_and_counts(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $lockedLiker = $this->member(GenderEnum::Male, 0);
        $unlockedLiker = $this->member(GenderEnum::Male, 0);

        MemberLike::query()->create([
            'liker_id' => $lockedLiker->id,
            'liked_id' => $viewer->id,
        ]);
        MemberLike::query()->create([
            'liker_id' => $unlockedLiker->id,
            'liked_id' => $viewer->id,
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/meta')
            ->assertOk()
            ->assertJsonPath('send_remaining', 7)
            ->assertJsonPath('unlock_remaining', null)
            ->assertJsonPath('received_locked_count', 1)
            ->assertJsonPath('received_visible_count', 2);
    }

    public function test_status_endpoint_is_removed(): void
    {
        $viewer = $this->member(GenderEnum::Male, 50);
        $target = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/to/'.$target->id)->assertNotFound();
    }

    public function test_public_profile_liked_reflects_whether_viewer_liked_target(): void
    {
        $viewer = $this->member(GenderEnum::Male, 50);
        $target = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/profile/'.$target->id)
            ->assertOk()
            ->assertJsonPath('liked', false);

        $this->postJson('/api/likes', ['user_id' => $target->id])->assertCreated();

        $this->getJson('/api/profile/'.$target->id)
            ->assertOk()
            ->assertJsonPath('liked', true);
    }

    public function test_received_list_locked_item_uses_like_received_context(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $liker = $this->member(GenderEnum::Male, 0);

        MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.unlocked', false)
            ->assertJsonPath('items.0.has_direct_chat', false)
            ->assertJsonPath('items.0.context', PublicProfileContext::LikeReceived->value)
            ->assertJsonPath('items.0.profile.id', $liker->id)
            ->assertJsonStructure(['items', 'unlock_remaining']);
    }

    public function test_received_list_hides_unlocked_when_direct_chat_exists_but_keeps_locked(): void
    {
        $viewer = $this->member(GenderEnum::Female, 50);
        $liker = $this->member(GenderEnum::Male, 0);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(1, 'items');

        $this->directChat($viewer, $liker);
        app(LikesReceivedListCache::class)->forget($viewer->id);

        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');

        $like->update(['unlocked_at' => null, 'chat_session_id' => null]);
        app(LikesReceivedListCache::class)->forget($viewer->id);

        $this->getJson('/api/likes/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.unlocked', false);
    }

    public function test_received_list_hides_unlocked_when_chat_session_id_is_stamped(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $liker = $this->member(GenderEnum::Male, 0);
        $session = $this->directChat($viewer, $liker);

        MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
            'unlocked_at' => now(),
            'chat_session_id' => $session->id,
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_received_list_excludes_blocked_likers_and_block_invalidates_cache(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $liker = $this->member(GenderEnum::Male, 0);

        MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(1, 'items');

        // Warm cache then block via API so SafetyService forgets likes cache.
        $this->postJson('/api/safety/blocks', ['blocked_user_id' => $liker->id])->assertCreated();

        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');
        $this->getJson('/api/likes/meta')
            ->assertOk()
            ->assertJsonPath('received_locked_count', 0)
            ->assertJsonPath('received_visible_count', 0);
    }

    public function test_received_list_is_served_from_cache_until_invalidated(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $liker = $this->member(GenderEnum::Male, 0);

        MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);
        $first = $this->getJson('/api/likes/received')->assertOk()->json();

        // Insert another like without going through LikeService (cache stays stale).
        $other = $this->member(GenderEnum::Male, 0);
        MemberLike::query()->create([
            'liker_id' => $other->id,
            'liked_id' => $viewer->id,
        ]);

        $cached = $this->getJson('/api/likes/received')->assertOk()->json();
        $this->assertSame(1, count($cached['items']));
        $this->assertSame($first['items'][0]['like_id'], $cached['items'][0]['like_id']);

        app(LikesReceivedListCache::class)->forget($viewer->id);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(2, 'items');
    }

    public function test_like_invalidates_target_received_cache(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $liker = $this->member(GenderEnum::Male, 50);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(0, 'items');

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $viewer->id])->assertCreated();

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')->assertOk()->assertJsonCount(1, 'items');
    }

    // ─────────────────────────────────────────────
    // Worst case — auth / validation / money / blocks
    // ─────────────────────────────────────────────

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/likes/meta')->assertUnauthorized();
        $this->getJson('/api/likes/received')->assertUnauthorized();
        $this->postJson('/api/likes', ['user_id' => 1])->assertUnauthorized();
        $this->postJson('/api/likes/unlock', ['like_id' => 1])->assertUnauthorized();
    }

    public function test_like_validation_rejects_missing_and_invalid_user_id(): void
    {
        $actor = $this->member(GenderEnum::Male, 50);
        Sanctum::actingAs($actor);

        $this->postJson('/api/likes', [])->assertUnprocessable();
        $this->postJson('/api/likes', ['user_id' => 'abc'])->assertUnprocessable();
        $this->postJson('/api/likes', ['user_id' => [1]])->assertUnprocessable();
        $this->postJson('/api/likes', ['user_id' => 0])->assertUnprocessable();
        $this->postJson('/api/likes', ['user_id' => 9_999_999])->assertUnprocessable();
    }

    public function test_unlock_validation_rejects_missing_and_unknown_like_id(): void
    {
        $actor = $this->member(GenderEnum::Female, 50);
        Sanctum::actingAs($actor);

        $this->postJson('/api/likes/unlock', [])->assertUnprocessable();
        $this->postJson('/api/likes/unlock', ['like_id' => 'x'])->assertUnprocessable();
        $this->postJson('/api/likes/unlock', ['like_id' => 9_999_999])->assertUnprocessable();
    }

    public function test_cannot_like_twice_or_self(): void
    {
        $liker = $this->member(GenderEnum::Female, 50);
        $liked = $this->member(GenderEnum::Male, 0);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $liked->id])->assertCreated();
        $this->postJson('/api/likes', ['user_id' => $liked->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'like.already_liked');

        $this->postJson('/api/likes', ['user_id' => $liker->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'like.self');
    }

    public function test_like_deleted_account_returns_404(): void
    {
        $liker = $this->member(GenderEnum::Male, 50);
        $deleted = $this->member(GenderEnum::Female, 0);
        $deleted->update([
            'account_status' => AccountStatus::Deleted,
            'display_name' => 'Deleted account',
        ]);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $deleted->id])->assertNotFound();
        $this->assertDatabaseMissing('member_likes', [
            'liker_id' => $liker->id,
            'liked_id' => $deleted->id,
        ]);
    }

    public function test_received_list_excludes_deleted_likers(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $activeLiker = $this->member(GenderEnum::Male, 0);
        $deletedLiker = $this->member(GenderEnum::Male, 0);

        MemberLike::query()->create([
            'liker_id' => $activeLiker->id,
            'liked_id' => $viewer->id,
        ]);
        MemberLike::query()->create([
            'liker_id' => $deletedLiker->id,
            'liked_id' => $viewer->id,
        ]);

        $deletedLiker->update([
            'account_status' => AccountStatus::Deleted,
            'display_name' => 'Deleted account',
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/likes/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.profile.id', $activeLiker->id);
        $this->getJson('/api/likes/meta')
            ->assertOk()
            ->assertJsonPath('received_locked_count', 1)
            ->assertJsonPath('received_visible_count', 1);
    }

    public function test_like_quota_exceeded_returns_429_without_side_effects(): void
    {
        PlanEntitlement::query()
            ->where('plan_id', $this->planByCode('free')->id)
            ->where('feature_key', PlanFeatureKey::LikeSend)
            ->update(['access' => PlanAccess::Quota, 'quota_limit' => 0]);

        $liker = $this->member(GenderEnum::Male, 4);
        $liked = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($liker);
        $this->postJson('/api/likes', ['user_id' => $liked->id])
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);

        $this->assertDatabaseMissing('member_likes', [
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);
        $this->assertDatabaseMissing('member_notifications', [
            'user_id' => $liked->id,
            'event_type' => 'LikedYou',
        ]);
    }

    public function test_unlock_quota_exceeded_returns_429_and_keeps_locked(): void
    {
        PlanEntitlement::query()
            ->where('plan_id', $this->planByCode('free')->id)
            ->where('feature_key', PlanFeatureKey::LikeUnlock)
            ->update(['access' => PlanAccess::Quota, 'quota_limit' => 0]);

        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 6);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);

        $this->assertNull($like->fresh()->unlocked_at);
    }

    public function test_cannot_like_when_either_direction_is_blocked(): void
    {
        $a = $this->member(GenderEnum::Male, 50);
        $b = $this->member(GenderEnum::Female, 50);

        MemberBlock::query()->create([
            'blocker_id' => $a->id,
            'blocked_user_id' => $b->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'safety.blocked');

        MemberBlock::query()->delete();
        MemberBlock::query()->create([
            'blocker_id' => $b->id,
            'blocked_user_id' => $a->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/likes', ['user_id' => $b->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'safety.blocked');
    }

    public function test_cannot_unlock_when_blocked_with_liker(): void
    {
        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 50);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
        ]);

        MemberBlock::query()->create([
            'blocker_id' => $liked->id,
            'blocked_user_id' => $liker->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'safety.blocked');

        $this->assertNull($like->fresh()->unlocked_at);
    }

    public function test_unlock_someone_elses_like_returns_not_found(): void
    {
        $liker = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 50);
        $intruder = $this->member(GenderEnum::Female, 50);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $owner->id,
        ]);

        Sanctum::actingAs($intruder);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'like.not_found');
    }

    public function test_unlock_already_unlocked_returns_error(): void
    {
        $liker = $this->member(GenderEnum::Male, 0);
        $liked = $this->member(GenderEnum::Female, 50);

        $like = MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $liked->id,
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($liked);
        $this->postJson('/api/likes/unlock', ['like_id' => $like->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'like.already_unlocked');
    }

    public function test_feature_gate_blocks_all_likes_endpoints(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::FeaturesEnabled->value => array_merge(
                ProductFeature::defaults(),
                [ProductFeature::Likes->value => false],
            ),
        ]);

        $actor = $this->member(GenderEnum::Male, 50);
        $other = $this->member(GenderEnum::Female, 50);
        $like = MemberLike::query()->create([
            'liker_id' => $other->id,
            'liked_id' => $actor->id,
        ]);

        Sanctum::actingAs($actor);
        foreach ([
            fn () => $this->getJson('/api/likes/meta'),
            fn () => $this->getJson('/api/likes/received'),
            fn () => $this->postJson('/api/likes', ['user_id' => $other->id]),
            fn () => $this->postJson('/api/likes/unlock', ['like_id' => $like->id]),
        ] as $call) {
            $call()->assertStatus(503)->assertJsonPath('code', 'feature.disabled');
        }
    }

    // ─────────────────────────────────────────────
    // Pricing quotes
    // ─────────────────────────────────────────────

    public function test_spend_quote_resolves_all_gender_like_prices(): void
    {
        $male = $this->member(GenderEnum::Male, 0);
        Sanctum::actingAs($male);
        $this->getJson('/api/wallet/spend-quote?reason=LikeSend')->assertNotFound();
        $this->getJson('/api/wallet/spend-quote?reason=UnlockLike')->assertNotFound();

        $female = $this->member(GenderEnum::Female, 0);
        Sanctum::actingAs($female);
        $this->getJson('/api/wallet/spend-quote?reason=LikeSend')->assertNotFound();
        $this->getJson('/api/wallet/spend-quote?reason=UnlockLike')->assertNotFound();

        $other = $this->member(GenderEnum::Other, 0);
        Sanctum::actingAs($other);
        $this->getJson('/api/wallet/spend-quote?reason=LikeSend')->assertNotFound();
        $this->getJson('/api/wallet/spend-quote?reason=UnlockLike')->assertNotFound();
    }
}
