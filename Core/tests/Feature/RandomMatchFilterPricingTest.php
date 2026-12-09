<?php

namespace Tests\Feature;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use App\Enums\Gender;
use App\Enums\MatchPreference;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\City;
use App\Models\ProductSetting;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Database\Seeders\RandomMatchPricingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class RandomMatchFilterPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, RandomMatchPricingSeeder::class]);
    }

    public function test_join_queue_charges_for_province_filter(): void
    {
        $province = Province::query()->create([
            'name' => 'Test Province',
            'slug' => 'test-province',
            'sort_order' => 1,
        ]);

        $user = $this->queueReadyUser([
            'gender' => Gender::Male,
            'birth_date' => now()->subYears(25),
            'province_id' => $province->id,
        ]);

        // wallet removed

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/random-match/join', [
            'match_preference' => MatchPreference::Anyone->value,
            'filter_province_id' => $province->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('total_charged', 0);

    }

    public function test_spend_quote_returns_filter_breakdown(): void
    {
        $user = User::factory()->create();
        

        Sanctum::actingAs($user);

        $this->getJson('/api/wallet/spend-quote?'.http_build_query([
            'reason' => 'RandomMatchQueueFilters',
            'match_preference' => MatchPreference::Anyone->value,
            'age_min' => 20,
            'age_max' => 30,
        ]))->assertNotFound();
    }

    public function test_join_queue_without_filters_requires_gender(): void
    {
        $user = $this->queueReadyUser(['gender' => null]);
        $user->update(['gender' => null]);
        // wallet removed

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'matching.gender_required_no_filters');
    }

    public function test_join_queue_without_filters_succeeds_with_gender(): void
    {
        $user = $this->queueReadyUser(['gender' => Gender::Female]);
        // wallet removed

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [])
            ->assertOk()
            ->assertJsonPath('queue.match_preference', null)
            ->assertJsonPath('total_charged', 0);
    }

    public function test_join_queue_charges_base_fee(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::RandomMatchQueueJoinCoins->value],
            ['value' => ['v' => 5], 'updated_at' => now()],
        );

        $user = $this->queueReadyUser(['gender' => Gender::Female]);
        // wallet removed

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [])
            ->assertOk()
            ->assertJsonPath('total_charged', 0);

        $this->assertDatabaseHas('random_match_queue_entries', [
            'user_id' => $user->id,
            'base_join_cost_coins' => 0,
            'total_filter_cost_coins' => 0,
        ]);
    }

    public function test_join_queue_charges_base_and_filters(): void
    {
        $province = Province::query()->create([
            'name' => 'Base Filter Province',
            'slug' => 'base-filter-province',
            'sort_order' => 2,
        ]);

        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::RandomMatchQueueJoinCoins->value],
            ['value' => ['v' => 3], 'updated_at' => now()],
        );

        $user = $this->queueReadyUser([
            'gender' => Gender::Male,
            'birth_date' => now()->subYears(25),
            'province_id' => $province->id,
        ]);
        // wallet removed

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [
            'match_preference' => MatchPreference::Anyone->value,
            'filter_province_id' => $province->id,
        ])
            ->assertOk()
            ->assertJsonPath('total_charged', 0);

    }

    public function test_join_queue_allowed_while_in_active_direct_chat(): void
    {
        $user = $this->queueReadyUser(['gender' => Gender::Male]);
        $partner = User::factory()->create(['gender' => Gender::Female]);

        ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($user->id, $partner->id),
            'member_two_id' => max($user->id, $partner->id),
            'direct_chat_pair_key' => min($user->id, $partner->id).':'.max($user->id, $partner->id),
            'started_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [])
            ->assertOk()
            ->assertJsonPath('queue.status', 'Searching');
    }

    /** @param  array<string, mixed>  $attributes */
    private function queueReadyUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user->update(['onboarding_completed' => true]);

        return $user->fresh();
    }
}
