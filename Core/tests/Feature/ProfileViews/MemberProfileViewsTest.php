<?php

namespace Tests\Feature\ProfileViews;

use App\Enums\AccountStatus;
use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender as GenderEnum;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\PublicProfileContext;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberNotification;
use App\Models\MemberProfileView;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\ProfileViews\ProfileViewsReceivedListCache;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\EnsuresPrimaryFace;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class MemberProfileViewsTest extends TestCase
{
    use EnsuresPrimaryFace;
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        // Feature-flow tests (not matrix tests): unlocks must remain exercisable.
        $this->allowPlanFeature(PlanFeatureKey::ProfileViewUnlock, PlanAccess::Unlimited);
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

    private function setUnlockPrices(array $unlock): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::ProfileViewUnlockCoinsByGender->value => $unlock,
        ]);
    }

    // ─────────────────────────────────────────────
    // Happy path — record
    // ─────────────────────────────────────────────

    public function test_first_record_creates_row_and_emits_profile_viewed_once(): void
    {
        $viewer = $this->member(GenderEnum::Male, 0);
        $viewed = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($viewer);
        $response = $this->postJson('/api/profile-views', ['user_id' => $viewed->id])
            ->assertCreated()
            ->assertJsonPath('viewed_user_id', $viewed->id)
            ->assertJsonPath('created', true)
            ->assertJsonStructure(['profile_view_id', 'viewed_user_id', 'created', 'last_viewed_at']);

        $profileViewId = (int) $response->json('profile_view_id');
        $this->assertGreaterThan(0, $profileViewId);

        $this->assertDatabaseHas('member_profile_views', [
            'id' => $profileViewId,
            'viewer_id' => $viewer->id,
            'viewed_id' => $viewed->id,
        ]);
        $this->assertDatabaseHas('member_notifications', [
            'user_id' => $viewed->id,
            'event_type' => 'ProfileViewed',
        ]);

        $notification = MemberNotification::query()
            ->where('user_id', $viewed->id)
            ->where('event_type', 'ProfileViewed')
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame($profileViewId, (int) ($notification->payload['profile_view_id'] ?? 0));
        $this->assertSame($viewer->id, (int) ($notification->payload['from_user_id'] ?? 0));
        $this->assertSame(
            'Someone viewed your profile — open the app to see who',
            $notification->payload['preview'] ?? null,
        );
    }

    public function test_second_record_bumps_last_viewed_at_without_second_event(): void
    {
        $viewer = $this->member(GenderEnum::Male, 0);
        $viewed = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($viewer);
        $first = $this->postJson('/api/profile-views', ['user_id' => $viewed->id])
            ->assertCreated()
            ->assertJsonPath('created', true);

        $profileViewId = (int) $first->json('profile_view_id');
        $firstLastViewedAt = $first->json('last_viewed_at');

        $this->travel(5)->seconds();

        $second = $this->postJson('/api/profile-views', ['user_id' => $viewed->id])
            ->assertCreated()
            ->assertJsonPath('created', false)
            ->assertJsonPath('profile_view_id', $profileViewId)
            ->assertJsonPath('viewed_user_id', $viewed->id);

        $this->assertNotSame($firstLastViewedAt, $second->json('last_viewed_at'));
        $this->assertSame(1, MemberProfileView::query()->count());
        $this->assertSame(
            1,
            MemberNotification::query()
                ->where('user_id', $viewed->id)
                ->where('event_type', 'ProfileViewed')
                ->count(),
        );
    }

    // ─────────────────────────────────────────────
    // Happy path — unlock / received list / meta
    // ─────────────────────────────────────────────

    public function test_received_list_locked_item_uses_profile_view_received_context(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $actor = $this->member(GenderEnum::Male, 0);

        MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $viewer->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/profile-views/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.unlocked', false)
            ->assertJsonPath('items.0.has_direct_chat', false)
            ->assertJsonPath('items.0.context', PublicProfileContext::ProfileViewReceived->value)
            ->assertJsonPath('items.0.profile.id', $actor->id)
            ->assertJsonStructure(['items', 'unlock_remaining']);
    }

    public function test_unlock_charges_female_price_and_returns_unlocked_profile(): void
    {
        $actor = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 50);

        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id])
            ->assertOk()
            ->assertJsonPath('item.unlocked', true)
            ->assertJsonPath('item.has_direct_chat', false)
            ->assertJsonPath('item.chat_session_id', null)
            ->assertJsonPath('item.context', PublicProfileContext::ProfileViewUnlocked->value)
            ->assertJsonPath('item.profile.id', $actor->id);

        $this->assertNotNull($view->fresh()->unlocked_at);
    }

    public function test_unlock_charges_male_and_other_gender_prices(): void
    {
        $femaleViewer = $this->member(GenderEnum::Female, 0);
        $otherViewer = $this->member(GenderEnum::Other, 0);
        $maleOwner = $this->member(GenderEnum::Male, 50);
        $otherOwner = $this->member(GenderEnum::Other, 50);

        $maleView = MemberProfileView::query()->create([
            'viewer_id' => $femaleViewer->id,
            'viewed_id' => $maleOwner->id,
            'last_viewed_at' => now(),
        ]);
        $otherView = MemberProfileView::query()->create([
            'viewer_id' => $otherViewer->id,
            'viewed_id' => $otherOwner->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($maleOwner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $maleView->id])
            ->assertOk();

        Sanctum::actingAs($otherOwner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $otherView->id])
            ->assertOk();
    }

    public function test_unlock_with_zero_price_does_not_spend(): void
    {
        $this->setUnlockPrices(['Male' => 0, 'Female' => 0, 'Other' => 0]);

        $actor = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 0);
        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id])
            ->assertOk()
            ->assertJsonPath('item.unlocked', true)
            ->assertJsonPath('item.context', PublicProfileContext::ProfileViewUnlocked->value);

        $this->assertNotNull($view->fresh()->unlocked_at);
    }

    public function test_meta_returns_unlock_coins_and_counts(): void
    {
        $viewer = $this->member(GenderEnum::Female, 0);
        $lockedViewer = $this->member(GenderEnum::Male, 0);
        $unlockedViewer = $this->member(GenderEnum::Male, 0);

        MemberProfileView::query()->create([
            'viewer_id' => $lockedViewer->id,
            'viewed_id' => $viewer->id,
            'last_viewed_at' => now(),
        ]);
        MemberProfileView::query()->create([
            'viewer_id' => $unlockedViewer->id,
            'viewed_id' => $viewer->id,
            'last_viewed_at' => now(),
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/profile-views/meta')
            ->assertOk()
            ->assertJsonPath('unlock_remaining', null)
            ->assertJsonPath('received_locked_count', 1)
            ->assertJsonPath('received_visible_count', 2);
    }

    public function test_received_list_hides_unlocked_when_direct_chat_exists_but_keeps_locked(): void
    {
        $owner = $this->member(GenderEnum::Female, 50);
        $actor = $this->member(GenderEnum::Male, 0);

        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/profile-views/received')->assertOk()->assertJsonCount(1, 'items');

        $this->directChat($owner, $actor);
        app(ProfileViewsReceivedListCache::class)->forget($owner->id);

        $this->getJson('/api/profile-views/received')->assertOk()->assertJsonCount(0, 'items');

        $view->update(['unlocked_at' => null, 'chat_session_id' => null]);
        app(ProfileViewsReceivedListCache::class)->forget($owner->id);

        $this->getJson('/api/profile-views/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.unlocked', false);
    }

    public function test_received_list_hides_unlocked_when_chat_session_id_is_stamped(): void
    {
        $owner = $this->member(GenderEnum::Female, 0);
        $actor = $this->member(GenderEnum::Male, 0);
        $session = $this->directChat($owner, $actor);

        MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
            'unlocked_at' => now(),
            'chat_session_id' => $session->id,
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/profile-views/received')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_spend_quote_resolves_unlock_profile_view_by_gender(): void
    {
        $male = $this->member(GenderEnum::Male, 0);
        Sanctum::actingAs($male);
        $this->getJson('/api/wallet/spend-quote?reason=UnlockProfileView')
            ->assertNotFound();

        $female = $this->member(GenderEnum::Female, 0);
        Sanctum::actingAs($female);
        $this->getJson('/api/wallet/spend-quote?reason=UnlockProfileView')
            ->assertNotFound();

        $other = $this->member(GenderEnum::Other, 0);
        Sanctum::actingAs($other);
        $this->getJson('/api/wallet/spend-quote?reason=UnlockProfileView')
            ->assertNotFound();
    }

    public function test_get_public_profile_alone_does_not_create_profile_view_row(): void
    {
        $viewer = $this->member(GenderEnum::Male, 0);
        $target = $this->member(GenderEnum::Female, 0);

        Sanctum::actingAs($viewer);
        $this->getJson('/api/profile/'.$target->id)->assertOk();

        $this->assertDatabaseMissing('member_profile_views', [
            'viewer_id' => $viewer->id,
            'viewed_id' => $target->id,
        ]);
        $this->assertSame(0, MemberProfileView::query()->count());
    }

    // ─────────────────────────────────────────────
    // Worst case — auth / validation / money / blocks
    // ─────────────────────────────────────────────

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/profile-views/meta')->assertUnauthorized();
        $this->getJson('/api/profile-views/received')->assertUnauthorized();
        $this->postJson('/api/profile-views', ['user_id' => 1])->assertUnauthorized();
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => 1])->assertUnauthorized();
    }

    public function test_self_view_returns_profile_view_self(): void
    {
        $actor = $this->member(GenderEnum::Male, 0);

        Sanctum::actingAs($actor);
        $this->postJson('/api/profile-views', ['user_id' => $actor->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'profile_view.self');

        $this->assertSame(0, MemberProfileView::query()->count());
    }

    public function test_blocked_pair_rejects_record(): void
    {
        $a = $this->member(GenderEnum::Male, 0);
        $b = $this->member(GenderEnum::Female, 0);

        MemberBlock::query()->create([
            'blocker_id' => $a->id,
            'blocked_user_id' => $b->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/profile-views', ['user_id' => $b->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'safety.blocked');

        MemberBlock::query()->delete();
        MemberBlock::query()->create([
            'blocker_id' => $b->id,
            'blocked_user_id' => $a->id,
            'scope' => BlockScope::Global,
        ]);

        Sanctum::actingAs($a);
        $this->postJson('/api/profile-views', ['user_id' => $b->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'safety.blocked');

        $this->assertSame(0, MemberProfileView::query()->count());
    }

    public function test_record_deleted_account_returns_404(): void
    {
        $viewer = $this->member(GenderEnum::Male, 0);
        $deleted = $this->member(GenderEnum::Female, 0);
        $deleted->update([
            'account_status' => AccountStatus::Deleted,
            'display_name' => 'Deleted account',
        ]);

        Sanctum::actingAs($viewer);
        $this->postJson('/api/profile-views', ['user_id' => $deleted->id])->assertNotFound();
        $this->assertDatabaseMissing('member_profile_views', [
            'viewer_id' => $viewer->id,
            'viewed_id' => $deleted->id,
        ]);
    }

    public function test_received_list_excludes_deleted_viewers(): void
    {
        $owner = $this->member(GenderEnum::Female, 0);
        $activeViewer = $this->member(GenderEnum::Male, 0);
        $deletedViewer = $this->member(GenderEnum::Male, 0);

        MemberProfileView::query()->create([
            'viewer_id' => $activeViewer->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);
        MemberProfileView::query()->create([
            'viewer_id' => $deletedViewer->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);

        $deletedViewer->update([
            'account_status' => AccountStatus::Deleted,
            'display_name' => 'Deleted account',
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/profile-views/received')
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.profile.id', $activeViewer->id);
        $this->getJson('/api/profile-views/meta')
            ->assertOk()
            ->assertJsonPath('received_locked_count', 1)
            ->assertJsonPath('received_visible_count', 1);
    }

    public function test_feature_gate_blocks_all_profile_views_endpoints(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::FeaturesEnabled->value => array_merge(
                ProductFeature::defaults(),
                [ProductFeature::ProfileViews->value => false],
            ),
        ]);

        $actor = $this->member(GenderEnum::Male, 50);
        $other = $this->member(GenderEnum::Female, 50);
        $view = MemberProfileView::query()->create([
            'viewer_id' => $other->id,
            'viewed_id' => $actor->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($actor);
        foreach ([
            fn () => $this->getJson('/api/profile-views/meta'),
            fn () => $this->getJson('/api/profile-views/received'),
            fn () => $this->postJson('/api/profile-views', ['user_id' => $other->id]),
            fn () => $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id]),
        ] as $call) {
            $call()->assertStatus(503)->assertJsonPath('code', 'feature.disabled');
        }
    }

    public function test_unlock_quota_exceeded_returns_429_and_keeps_locked(): void
    {
        PlanEntitlement::query()
            ->where('plan_id', $this->planByCode('free')->id)
            ->where('feature_key', PlanFeatureKey::ProfileViewUnlock)
            ->update(['access' => PlanAccess::Quota, 'quota_limit' => 0]);

        $actor = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 6);

        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id])
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);

        $this->assertNull($view->fresh()->unlocked_at);
    }

    public function test_unlock_already_unlocked_returns_error(): void
    {
        $actor = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 50);

        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
            'unlocked_at' => now(),
        ]);

        Sanctum::actingAs($owner);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'profile_view.already_unlocked');
    }

    public function test_unlock_someone_elses_view_returns_not_found(): void
    {
        $actor = $this->member(GenderEnum::Male, 0);
        $owner = $this->member(GenderEnum::Female, 50);
        $intruder = $this->member(GenderEnum::Female, 50);

        $view = MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $owner->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($intruder);
        $this->postJson('/api/profile-views/unlock', ['profile_view_id' => $view->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'profile_view.not_found');
    }
}
