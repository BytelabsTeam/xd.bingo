<?php

namespace Tests\Feature\Discovery;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\DiscoveryListSlot;
use App\Enums\Gender;
use App\Enums\ProductSettingKey;
use App\Models\ChatSession;
use App\Models\City;
use App\Models\Province;
use App\Models\User;
use App\Services\Discovery\DiscoveryListCache;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DiscoveryFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'array'))->flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_page_one_reload_returns_the_same_feed_order(): void
    {
        $viewer = $this->viewer();
        $first = $this->candidate(['display_name' => 'A', 'last_active_at' => now()->subMinutes(2)]);
        $second = $this->candidate(['display_name' => 'B', 'last_active_at' => now()->subMinutes(1)]);

        Sanctum::actingAs($viewer);

        $page1 = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();

        $this->assertSame(
            collect($page1->json('items'))->pluck('id')->all(),
            collect($reload->json('items'))->pluck('id')->all(),
        );
        $this->assertContains($first->id, $page1->json('items.*.id'));
        $this->assertContains($second->id, $page1->json('items.*.id'));
        $this->assertFalse($page1->json('charged'));
    }

    public function test_page_two_slices_the_same_feed_without_reranking(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 2,
        ]);

        $viewer = $this->viewer();
        $this->candidate(['last_active_at' => now()->subMinutes(3)]);
        $this->candidate(['last_active_at' => now()->subMinutes(2)]);
        $this->candidate(['last_active_at' => now()->subMinutes(1)]);

        Sanctum::actingAs($viewer);

        $page1 = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $page2 = $this->getJson('/api/discovery/list?page=2')->assertOk();

        $page1Ids = collect($page1->json('items'))->pluck('id')->all();
        $page2Ids = collect($page2->json('items'))->pluck('id')->all();

        $this->assertCount(2, $page1Ids);
        $this->assertCount(1, $page2Ids);
        $this->assertEmpty(array_intersect($page1Ids, $page2Ids));
        $this->assertFalse($page2->json('charged'));
        $this->assertTrue($page1->json('has_more'));
        $this->assertFalse($page2->json('has_more'));
    }

    public function test_feed_is_capped_at_max_list_size(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryMaxListSize->value => 5,
            ProductSettingKey::DiscoveryPageSize->value => 50,
        ]);

        $viewer = $this->viewer();
        for ($i = 0; $i < 12; $i++) {
            $this->candidate(['last_active_at' => now()->subMinutes($i)]);
        }

        Sanctum::actingAs($viewer);

        $page = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->assertCount(5, $page->json('items'));
        $this->assertFalse($page->json('has_more'));

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('max_unlocked_page', 1)
            ->assertJsonPath('next_page_coins', 0);
    }

    public function test_feed_does_not_rebuild_on_wall_clock_without_exhausted(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-14 10:00:00', 'UTC'));

        $viewer = $this->viewer();
        $seenA = $this->candidate(['display_name' => 'Seen A', 'last_active_at' => now()]);
        $seenB = $this->candidate(['display_name' => 'Seen B', 'last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $firstPeriod = (string) $first->json('period_id');
        $this->assertEqualsCanonicalizing(
            [$seenA->id, $seenB->id],
            collect($first->json('items'))->pluck('id')->all(),
        );

        Carbon::setTestNow(Carbon::parse('2026-07-14 12:31:00', 'UTC'));
        $fresh = $this->candidate(['display_name' => 'Fresh', 'last_active_at' => now()]);

        $second = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $ids = collect($second->json('items'))->pluck('id')->all();

        $this->assertSame($firstPeriod, (string) $second->json('period_id'));
        $this->assertEqualsCanonicalizing([$seenA->id, $seenB->id], $ids);
        $this->assertNotContains($fresh->id, $ids);
    }

    public function test_recency_breaks_ties_without_location_bias(): void
    {
        $homeProvince = Province::query()->create([
            'name' => 'Home Province',
            'slug' => 'home-province-'.uniqid(),
            'sort_order' => 1,
        ]);
        $homeCity = City::query()->create([
            'province_id' => $homeProvince->id,
            'name' => 'Home City',
            'slug' => 'home-city-'.uniqid(),
            'sort_order' => 1,
        ]);
        $remoteProvince = Province::query()->create([
            'name' => 'Remote Province',
            'slug' => 'remote-province-'.uniqid(),
            'sort_order' => 2,
        ]);
        $remoteCity = City::query()->create([
            'province_id' => $remoteProvince->id,
            'name' => 'Remote City',
            'slug' => 'remote-city-'.uniqid(),
            'sort_order' => 1,
        ]);

        $viewer = $this->viewer([
            'province_id' => $homeProvince->id,
            'city_id' => $homeCity->id,
        ]);

        $remoteNewer = $this->candidate([
            'province_id' => $remoteProvince->id,
            'city_id' => $remoteCity->id,
            'last_active_at' => now(),
        ]);
        $sameCityOlder = $this->candidate([
            'province_id' => $homeProvince->id,
            'city_id' => $homeCity->id,
            'last_active_at' => now()->subHours(2),
        ]);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertSame([$remoteNewer->id, $sameCityOlder->id], $ids);
    }

    public function test_zero_received_requests_rank_above_members_with_pending_or_accepted(): void
    {
        $viewer = $this->viewer();
        $busy = $this->candidate(['last_active_at' => now()]);
        $this->giveReceivedRequests($busy, 2);
        $newcomer = $this->candidate(['last_active_at' => now()->subHour()]);

        Sanctum::actingAs($viewer);

        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $ids = collect($items)->pluck('id')->all();
        $byId = collect($items)->keyBy('id');

        $this->assertLessThan(
            array_search($busy->id, $ids, true),
            array_search($newcomer->id, $ids, true),
        );
        $this->assertSame(DiscoveryListSlot::Newcomer->value, $byId[$newcomer->id]['slot_type']);
        $this->assertContains($byId[$busy->id]['slot_type'], [
            DiscoveryListSlot::Organic->value,
            DiscoveryListSlot::ActiveNow->value,
        ]);
    }

    public function test_pending_direct_request_with_viewer_is_excluded(): void
    {
        $viewer = $this->viewer();
        $pending = $this->candidate(['last_active_at' => now()]);
        $visible = $this->candidate(['last_active_at' => now()]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $viewer->id,
            'recipient_id' => $pending->id,
            'member_one_id' => $pending->id,
            'member_two_id' => $viewer->id,
            'request_status' => ChatRequestStatus::Pending,
            'request_expires_at' => now()->addHours(48),
        ]);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertNotContains($pending->id, $ids);
        $this->assertContains($visible->id, $ids);
    }

    public function test_spend_quote_for_next_page_is_zero(): void
    {
        $viewer = $this->viewer();
        Sanctum::actingAs($viewer);

        $this->getJson('/api/wallet/spend-quote?reason=DiscoveryListNextPage')
            ->assertNotFound();
    }

    public function test_rendered_cache_with_mismatched_period_is_rebuilt(): void
    {
        $viewer = $this->viewer();
        $real = $this->candidate(['display_name' => 'Real', 'last_active_at' => now()]);

        app(DiscoveryListCache::class)->putRenderedPage($viewer->id, 1, [
            'page' => 1,
            'page_size' => 50,
            'items' => [[
                'id' => 999_999,
                'display_name' => 'Ghost',
                'slot_type' => 'organic',
                'is_active_now' => false,
                'photos' => [],
            ]],
            'has_more' => false,
            'charged' => true,
            'period_id' => 'stale-period-bucket',
            'expires_at' => null,
        ]);

        Sanctum::actingAs($viewer);

        $response = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $ids = collect($response->json('items'))->pluck('id')->all();

        $this->assertNotSame('stale-period-bucket', $response->json('period_id'));
        $this->assertNotContains(999_999, $ids);
        $this->assertContains($real->id, $ids);
        $this->assertFalse($response->json('charged'));
    }

    /** @param  array<string, mixed>  $attributes */
    private function viewer(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'is_admin' => false,
            'profile_hidden' => false,
        ], $attributes));
    }

    /** @param  array<string, mixed>  $attributes */
    private function candidate(array $attributes = [], bool $withGalleryPhoto = true): User
    {
        $candidate = User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'is_admin' => false,
            'profile_hidden' => false,
            'break_enabled' => false,
            'last_active_at' => now(),
        ], $attributes));

        if ($withGalleryPhoto) {
            $candidate->profilePhotos()->create([
                'storage_path' => 'profile-photos/discovery-'.$candidate->id.'.jpg',
                'sort_order' => 0,
                'is_primary' => true,
                'face_detected' => true,
            ]);
        }

        return $candidate;
    }

    private function giveReceivedRequests(User $candidate, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $sender = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => Gender::Male,
            ]);

            ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectRequest,
                'status' => ChatSessionStatus::Ended,
                'initiator_id' => $sender->id,
                'recipient_id' => $candidate->id,
                'member_one_id' => $candidate->id,
                'member_two_id' => $sender->id,
                'request_status' => ChatRequestStatus::Pending,
                'request_expires_at' => now()->addHours(48),
            ]);
        }
    }
}
