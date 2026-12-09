<?php

namespace Tests\Feature\Miniapp;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Models\ChatSession;
use App\Models\MemberLike;
use App\Models\MemberProfileView;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class MiniappBootstrapTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_bootstrap_returns_slim_aggregated_payload(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'display_name' => 'Bootstrap User',
            'gender' => Gender::Female,
        ]);
        

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/miniapp/bootstrap')->assertOk();

        $response->assertJsonStructure([
            'profile' => [
                'id',
                'display_name',
                'gender',
                'avatar_path',
                'photos',
                'onboarding_completed',
                'profile_completed',
                'profile_completion_version',
                'verification_status',
                'is_admin',
                'is_beta',
                'province',
                'city',
            ],
            'subscription' => ['plan'],
            'entitlements',
            'remaining_quotas',
            'likes' => ['received_count'],
            'profile_views' => ['received_count'],
            'realtime' => [
                'broadcaster',
                'key',
                'host',
                'port',
                'scheme',
                'auth_endpoint',
                'user_channel',
                'events',
                'client_commands',
                'contract_version',
                'realtime_payload_version',
            ],
        ]);

        $response->assertJsonMissingPath('account');
        $response->assertJsonMissingPath('incoming_chat_requests');
        $response->assertJsonMissingPath('random_match_status');
        $response->assertJsonMissingPath('verification');

        $this->assertSame('free', $response->json('subscription.plan.code'));

        $profile = $response->json('profile');
        $this->assertNull($profile['province']);
        $this->assertNull($profile['city']);
        $this->assertSame([], $profile['photos'] ?? null);
        $this->assertArrayNotHasKey('tags', $profile);
        $this->assertArrayNotHasKey('own_tags', $profile);
        $this->assertArrayNotHasKey('bio', $profile);
        $this->assertArrayNotHasKey('height', $profile);
        $this->assertArrayNotHasKey('birth_date', $profile);
        $this->assertArrayNotHasKey('onboarding_tag_restart_available', $profile);
        $this->assertArrayNotHasKey('onboarding_tag_restart_used_at', $profile);

        $response->assertJsonPath('profile.id', $user->id);
        $response->assertJsonPath('profile.display_name', 'Bootstrap User');
        $response->assertJsonPath('profile.onboarding_completed', true);
        $response->assertJsonPath('profile.profile_completed', false);
        $response->assertJsonPath('profile.profile_completion_version', null);
        $response->assertJsonPath('profile.is_admin', false);
        $response->assertJsonPath('profile.is_beta', false);
        $response->assertJsonPath('subscription.plan.code', 'free');
        $response->assertJsonPath('likes.received_count', 0);
        $response->assertJsonPath('profile_views.received_count', 0);
        $this->assertSame(7, (int) ($response->json('remaining_quotas.like_send') ?? 0));
        $response->assertJsonPath('realtime.user_channel', 'user.'.$user->id);
        $response->assertJsonPath('realtime.broadcaster', 'reverb');

        $commands = $response->json('realtime.client_commands');
        $this->assertIsArray($commands);
        $this->assertContains('client-fetch-inbox', $commands);
        $this->assertContains('client-fetch-messages', $commands);
        $this->assertContains('client-delete-message', $commands);
        $this->assertContains('client-delete-chat', $commands);
        $this->assertContains('client-fetch-deleted-messages', $commands);
        $this->assertContains('client-edit-message', $commands);
        $this->assertContains('client-fetch-edited-messages', $commands);

        $events = $response->json('realtime.events');
        $this->assertIsArray($events);
        $this->assertContains('ChatInboxFetched', $events);
        $this->assertContains('ChatMessagesFetched', $events);
        $this->assertContains('ChatMessagesDeletedFetched', $events);
        $this->assertContains('ChatMessageDeleted', $events);
        $this->assertContains('ChatSessionDeleted', $events);
        $this->assertContains('ChatFetchFailed', $events);
    }

    public function test_bootstrap_profile_exposes_live_privilege_flags_even_when_cached(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'is_beta' => false,
            'is_admin' => false,
        ]);
        

        Sanctum::actingAs($user);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile.is_beta', false)
            ->assertJsonPath('profile.is_admin', false);

        $user->update(['is_beta' => true]);

        // Forever bootstrap cache still hits — flags must overlay from the live User row.
        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile.is_beta', true)
            ->assertJsonPath('profile.is_admin', false);
    }

    public function test_bootstrap_profile_includes_ordered_photos(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'avatar_path' => 'profile-photos/primary.jpg',
        ]);
        

        \App\Models\UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/second.jpg',
            'sort_order' => 1,
            'is_primary' => false,
            'face_detected' => true,
        ]);
        \App\Models\UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => 'profile-photos/primary.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        Sanctum::actingAs($user);

        $photos = $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->json('profile.photos');

        $this->assertCount(2, $photos);
        $this->assertTrue((bool) $photos[0]['is_primary']);
        $this->assertSame(0, (int) $photos[0]['sort_order']);
        $this->assertArrayHasKey('url', $photos[0]);
        $this->assertArrayHasKey('id', $photos[0]);
    }

    public function test_bootstrap_requires_authentication(): void
    {
        $this->getJson('/api/miniapp/bootstrap')->assertUnauthorized();
    }

    public function test_bootstrap_like_coin_costs_match_likes_meta(): void
    {
        $this->markTestSkipped("coin_costs removed in contract 7.0.0");
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        

        Sanctum::actingAs($user);

        $bootstrap = $this->getJson('/api/miniapp/bootstrap')->assertOk();
        $meta = $this->getJson('/api/likes/meta')->assertOk();
        $coinCosts = $bootstrap->json('coin_costs');

        $this->assertSame(
            (int) $meta->json('send_coins'),
            (int) ($coinCosts['like.send'] ?? 0),
        );
        $this->assertSame(
            (int) $meta->json('unlock_coins'),
            (int) ($coinCosts['like.unlock'] ?? 0),
        );
    }

    public function test_bootstrap_direct_message_coin_costs_match_product_settings(): void
    {
        $this->markTestSkipped("coin_costs removed in contract 7.0.0");
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DirectMessageToMemberCoinsByGender->value => [
                'Male' => 4,
                'Female' => 4,
                'Other' => 4,
            ],
            ProductSettingKey::DirectMessageToVerifiedMemberCoinsByGender->value => [
                'Male' => 9,
                'Female' => 9,
                'Other' => 9,
            ],
        ]);

        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);
        

        Sanctum::actingAs($user);

        $coinCosts = $this->getJson('/api/miniapp/bootstrap')->assertOk()->json('coin_costs');

        $this->assertSame(4, (int) ($coinCosts['direct_message.to_member'] ?? 0));
        $this->assertSame(9, (int) ($coinCosts['direct_message.to_verified_member'] ?? 0));
    }

    public function test_bootstrap_direct_message_coin_costs_are_viewer_gender_priced(): void
    {
        $this->markTestSkipped("coin_costs removed in contract 7.0.0");
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DirectMessageToMemberCoinsByGender->value => [
                'Male' => 10,
                'Female' => 3,
                'Other' => 7,
            ],
            ProductSettingKey::DirectMessageToVerifiedMemberCoinsByGender->value => [
                'Male' => 15,
                'Female' => 6,
                'Other' => 12,
            ],
        ]);

        $male = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
        ]);
        

        Sanctum::actingAs($male);
        $maleCosts = $this->getJson('/api/miniapp/bootstrap')->assertOk()->json('coin_costs');
        $this->assertSame(10, (int) ($maleCosts['direct_message.to_member'] ?? 0));
        $this->assertSame(15, (int) ($maleCosts['direct_message.to_verified_member'] ?? 0));

        $female = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);
        

        Sanctum::actingAs($female);
        $femaleCosts = $this->getJson('/api/miniapp/bootstrap')->assertOk()->json('coin_costs');
        $this->assertSame(3, (int) ($femaleCosts['direct_message.to_member'] ?? 0));
        $this->assertSame(6, (int) ($femaleCosts['direct_message.to_verified_member'] ?? 0));
    }

    public function test_bootstrap_likes_received_count_matches_visible_list(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $likerA = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $likerB = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $matchedLiker = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $blockedLiker = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        

        MemberLike::query()->create([
            'liker_id' => $likerA->id,
            'liked_id' => $viewer->id,
        ]);
        MemberLike::query()->create([
            'liker_id' => $likerB->id,
            'liked_id' => $viewer->id,
            'unlocked_at' => now(),
        ]);

        $matchedSession = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'initiator_id' => $matchedLiker->id,
            'recipient_id' => $viewer->id,
            'member_one_id' => min($viewer->id, $matchedLiker->id),
            'member_two_id' => max($viewer->id, $matchedLiker->id),
        ]);
        MemberLike::query()->create([
            'liker_id' => $matchedLiker->id,
            'liked_id' => $viewer->id,
            'unlocked_at' => now(),
            'matched_at' => now(),
            'chat_session_id' => $matchedSession->id,
        ]);
        MemberLike::query()->create([
            'liker_id' => $blockedLiker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);
        $this->postJson('/api/safety/blocks', ['blocked_user_id' => $blockedLiker->id])->assertCreated();

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('likes.received_count', 2);

        $this->getJson('/api/likes/meta')
            ->assertOk()
            ->assertJsonPath('received_visible_count', 2);
    }

    public function test_bootstrap_likes_received_count_is_zero_when_feature_disabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::FeaturesEnabled->value => array_merge(
                ProductFeature::defaults(),
                [ProductFeature::Likes->value => false],
            ),
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'is_beta' => false,
        ]);
        $liker = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        

        MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('likes.received_count', 0);
    }

    public function test_bootstrap_profile_views_received_count_is_zero_when_feature_disabled(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::FeaturesEnabled->value => array_merge(
                ProductFeature::defaults(),
                [ProductFeature::ProfileViews->value => false],
            ),
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'is_beta' => false,
        ]);
        $actor = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        

        MemberProfileView::query()->create([
            'viewer_id' => $actor->id,
            'viewed_id' => $viewer->id,
            'last_viewed_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile_views.received_count', 0);
    }

    public function test_bootstrap_includes_province_and_city_from_profile_cache(): void
    {
        $country = \App\Models\Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
        $province = \App\Models\Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-bootstrap',
            'sort_order' => 1,
        ]);
        $city = \App\Models\City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-bootstrap',
            'sort_order' => 1,
        ]);

        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);
        

        Sanctum::actingAs($user);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile.province.id', $province->id)
            ->assertJsonPath('profile.province.name', 'تهران')
            ->assertJsonPath('profile.city.id', $city->id)
            ->assertJsonPath('profile.city.name', 'تهران');
    }

    public function test_bootstrap_response_is_cached_and_overlays_live_subscription(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free');

        $cached = app(\App\Services\Miniapp\MiniappBootstrapResponseCache::class)->get($user->id);
        $this->assertNotNull($cached);

        $this->grantPlan($user, 'pro', 30);

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'pro');
    }

    public function test_bootstrap_overlays_live_coin_costs_after_product_settings_change(): void
    {
        $this->markTestSkipped("coin_costs removed in contract 7.0.0");
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
        ]);
        

        Sanctum::actingAs($user);

        $this->getJson('/api/miniapp/bootstrap')->assertOk();

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DirectMessageToMemberCoinsByGender->value => [
                'Male' => 11,
                'Female' => 11,
                'Other' => 11,
            ],
            ProductSettingKey::DirectMessageToVerifiedMemberCoinsByGender->value => [
                'Male' => 22,
                'Female' => 22,
                'Other' => 22,
            ],
        ]);

        $coinCosts = $this->getJson('/api/miniapp/bootstrap')->assertOk()->json('coin_costs');

        $this->assertSame(11, (int) ($coinCosts['direct_message.to_member'] ?? 0));
        $this->assertSame(22, (int) ($coinCosts['direct_message.to_verified_member'] ?? 0));
    }
}
