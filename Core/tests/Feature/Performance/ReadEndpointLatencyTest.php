<?php

namespace Tests\Feature\Performance;

use App\Enums\AccountStatus;
use App\Models\User;
use Database\Seeders\IranLocationsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReadEndpointLatencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(IranLocationsSeeder::class);
    }

    public function test_warmed_settings_uses_no_preference_queries(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        Sanctum::actingAs($user);
        $this->getJson('/api/settings')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $started = microtime(true);
        $this->getJson('/api/settings')->assertOk();
        $elapsedMs = (microtime(true) - $started) * 1000;

        $this->assertLessThan(100, $elapsedMs);

        $settingsQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'member_preferences'))
            ->count();

        $this->assertSame(0, $settingsQueries);
    }

    public function test_warmed_provinces_uses_zero_location_queries(): void
    {
        $this->getJson('/api/location/provinces')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $started = microtime(true);
        $this->getJson('/api/location/provinces')->assertOk();
        $elapsedMs = (microtime(true) - $started) * 1000;

        $this->assertLessThan(100, $elapsedMs);

        $locationQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'provinces'))
            ->count();

        $this->assertSame(0, $locationQueries);
    }

    public function test_warmed_spend_quote_uses_bounded_pricing_queries(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        

        Sanctum::actingAs($user);

        $this->getJson('/api/wallet/spend-quote?reason='.'retired')
            ->assertNotFound();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $started = microtime(true);
        $this->getJson('/api/wallet/spend-quote?reason='.'retired'.'&include_balance=0')
            ->assertNotFound();
        $elapsedMs = (microtime(true) - $started) * 1000;

        $this->assertLessThan(100, $elapsedMs);

        $pricingQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'random_match_filter'))
            ->count();

        $this->assertSame(0, $pricingQueries);
    }

    public function test_warmed_profile_uses_zero_tag_queries(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        Sanctum::actingAs($user);
        $this->getJson('/api/profile')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $started = microtime(true);
        $this->getJson('/api/profile')->assertOk();
        $elapsedMs = (microtime(true) - $started) * 1000;

        $this->assertLessThan(100, $elapsedMs);

        $tagQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'tag_assignments'))
            ->count();

        $this->assertSame(0, $tagQueries);
    }
}
