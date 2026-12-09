<?php

namespace Tests\Feature\Discovery;

use App\Enums\DiscoveryListSlot;
use App\Enums\Gender;
use App\Enums\ProductSettingKey;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class DiscoveryBreakAndBoostTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_settings_break_enabled_round_trip_and_excludes_from_discovery(): void
    {
        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $onBreak = $this->makeDiscoveryCandidate([
            'display_name' => 'On Break',
            'break_enabled' => true,
        ]);
        $visible = $this->makeDiscoveryCandidate([
            'display_name' => 'Visible',
            'break_enabled' => false,
        ]);

        Sanctum::actingAs($onBreak);
        $this->putJson('/api/settings', [
            'preferences' => ['break_enabled' => true],
        ])->assertOk()->assertJsonPath('preferences.break_enabled', true);

        $this->assertDatabaseHas('users', [
            'id' => $onBreak->id,
            'break_enabled' => true,
        ]);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('preferences.break_enabled', true);

        Sanctum::actingAs($viewer);
        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($onBreak->id, $ids);
    }

    public function test_boost_activate_consumes_plan_activations_and_extends(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryBoostDurationHours->value => 2,
        ]);

        $user = $this->makeDiscoveryViewer();
        $this->grantPlan($user, 'ultra', 30);

        Sanctum::actingAs($user);

        $first = $this->postJson('/api/discovery/boost')->assertCreated();
        $first->assertJsonPath('boost_days_spent', 1);
        $first->assertJsonPath('boost_days_remaining', 2);
        $first->assertJsonPath('duration_hours', 2);
        $this->assertNotNull($first->json('boost_expires_at'));

        $expiresFirst = $user->fresh()->boost_expires_at;
        $this->assertNotNull($expiresFirst);
        $this->assertTrue($expiresFirst->greaterThan(now()->addHour()));

        $this->travel(30)->minutes();

        $second = $this->postJson('/api/discovery/boost')->assertCreated();
        $second->assertJsonPath('boost_days_spent', 1);
        $second->assertJsonPath('boost_days_remaining', 1);

        $expiresSecond = $user->fresh()->boost_expires_at;
        $this->assertTrue($expiresSecond->greaterThan($expiresFirst));

        $third = $this->postJson('/api/discovery/boost')->assertCreated();
        $third->assertJsonPath('boost_days_remaining', 0);

        $this->postJson('/api/discovery/boost')
            ->assertStatus(429);
    }

    public function test_boost_activate_returns_403_on_free_plan(): void
    {
        $user = $this->makeDiscoveryViewer();

        Sanctum::actingAs($user);

        $this->postJson('/api/discovery/boost')->assertStatus(403);
        $this->assertNull($user->fresh()->boost_expires_at);
    }

    public function test_paid_boost_prepended_on_page_one(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $boosted = $this->makeDiscoveryCandidate([
            'display_name' => 'Boosted',
            'boost_expires_at' => now()->addHours(3),
        ]);
        $organic = $this->makeDiscoveryCandidate([
            'display_name' => 'Organic',
        ]);

        Sanctum::actingAs($viewer);
        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');

        $this->assertSame($boosted->id, $items[0]['id'] ?? null);
        $this->assertSame(DiscoveryListSlot::PaidBoost->value, $items[0]['slot_type'] ?? null);
        $this->assertContains($organic->id, collect($items)->pluck('id')->all());
    }

    public function test_live_paid_boost_appears_after_organic_feed_is_cached(): void
    {
        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $organic = $this->makeDiscoveryCandidate([
            'display_name' => 'Organic First',
            'last_active_at' => now(),
        ]);
        $laterBoosted = $this->makeDiscoveryCandidate([
            'display_name' => 'Later Boosted',
            'last_active_at' => now()->subMinutes(5),
        ]);

        Sanctum::actingAs($viewer);
        $before = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $this->assertSame($organic->id, $before[0]['id'] ?? null);
        $this->assertNotSame(DiscoveryListSlot::PaidBoost->value, $before[0]['slot_type'] ?? null);

        $laterBoosted->forceFill(['boost_expires_at' => now()->addHours(2)])->save();

        $after = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $this->assertSame($laterBoosted->id, $after[0]['id'] ?? null);
        $this->assertSame(DiscoveryListSlot::PaidBoost->value, $after[0]['slot_type'] ?? null);
        $this->assertContains($organic->id, collect($after)->pluck('id')->all());
        $this->assertSame(1, collect($after)->where('id', $laterBoosted->id)->count());
    }

    public function test_all_eligible_paid_boosts_prepend_ordered_by_expires_at(): void
    {
        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $boostA = $this->makeDiscoveryCandidate([
            'display_name' => 'Boost A',
            'boost_expires_at' => now()->addHours(1),
        ]);
        $boostB = $this->makeDiscoveryCandidate([
            'display_name' => 'Boost B',
            'boost_expires_at' => now()->addHours(5),
        ]);
        $boostC = $this->makeDiscoveryCandidate([
            'display_name' => 'Boost C',
            'boost_expires_at' => now()->addHours(3),
        ]);
        $boostD = $this->makeDiscoveryCandidate([
            'display_name' => 'Boost D',
            'boost_expires_at' => now()->addHours(2),
        ]);
        $organic = $this->makeDiscoveryCandidate(['display_name' => 'Organic']);

        Sanctum::actingAs($viewer);
        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $ids = collect($items)->pluck('id')->all();

        $this->assertSame(
            [$boostB->id, $boostC->id, $boostD->id, $boostA->id],
            array_slice($ids, 0, 4),
        );
        $this->assertTrue(
            collect($items)->take(4)->every(
                fn (array $item): bool => ($item['slot_type'] ?? null) === DiscoveryListSlot::PaidBoost->value,
            ),
        );
        $this->assertContains($organic->id, $ids);
    }

    public function test_seen_boosted_member_still_appears_as_paid_boost(): void
    {
        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $boosted = $this->makeDiscoveryCandidate([
            'display_name' => 'Seen Boosted',
            'boost_expires_at' => now()->addHours(4),
        ]);
        $organic = $this->makeDiscoveryCandidate(['display_name' => 'Organic']);

        Sanctum::actingAs($viewer);
        $this->postJson('/api/discovery/seen', ['user_id' => $boosted->id])->assertOk();

        $items = $this->getJson('/api/discovery/list?page=1')->assertOk()->json('items');
        $this->assertSame($boosted->id, $items[0]['id'] ?? null);
        $this->assertSame(DiscoveryListSlot::PaidBoost->value, $items[0]['slot_type'] ?? null);
        $this->assertContains($organic->id, collect($items)->pluck('id')->all());
    }

    public function test_boosted_user_on_break_is_not_injected(): void
    {
        $viewer = $this->makeDiscoveryViewer(['gender' => Gender::Male]);
        $boostedOnBreak = $this->makeDiscoveryCandidate([
            'boost_expires_at' => now()->addHours(3),
            'break_enabled' => true,
        ]);

        Sanctum::actingAs($viewer);
        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertNotContains($boostedOnBreak->id, $ids);
    }

    public function test_bootstrap_exposes_break_boost_and_boost_coin_cost(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryBoostCoins->value => 22,
        ]);

        $user = $this->makeDiscoveryViewer([
            'break_enabled' => true,
            'boost_expires_at' => now()->addHours(1),
        ]);
        

        Sanctum::actingAs($user);

        $bootstrap = $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('profile.break_enabled', true)
            ->json();

        $this->assertArrayNotHasKey('coin_costs', $bootstrap);
        $this->assertSame('free', $bootstrap['subscription']['plan']['code'] ?? null);

        $this->assertNotNull(
            $this->getJson('/api/miniapp/bootstrap')->json('profile.boost_expires_at'),
        );
    }

    public function test_spend_quote_for_discovery_boost(): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryBoostCoins->value => 18,
        ]);

        $user = $this->makeDiscoveryViewer();
        

        Sanctum::actingAs($user);

        $this->getJson('/api/wallet/spend-quote?reason=DiscoveryBoost')
            ->assertNotFound();
    }
}
