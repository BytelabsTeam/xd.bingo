<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use App\Services\Account\AccountMeResponseCache;
use App\Services\Auth\MemberAuthUserCache;
use App\Services\Auth\SanctumTokenCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberAuthPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_warmed_sanctum_token_cache_avoids_duplicate_token_lookup(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
        ]);

        $token = $user->createToken('api')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/settings', $headers)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/settings', $headers)->assertOk();

        $queries = collect(DB::getQueryLog())->pluck('query');

        $this->assertSame(0, $queries->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'personal_access_tokens')
        )->count());
    }

    public function test_warmed_auth_user_cache_avoids_users_table_lookup(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
        ]);

        $token = $user->createToken('api')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        $this->getJson('/api/realtime/config', $headers)->assertOk();

        $this->assertNotNull(app(SanctumTokenCache::class)->get($token));
        $this->assertNotNull(app(MemberAuthUserCache::class)->get($user->id));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/realtime/config', $headers)->assertOk();

        $queries = collect(DB::getQueryLog())->pluck('query');

        $this->assertSame(0, $queries->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'personal_access_tokens')
        )->count());

        $this->assertSame(0, $queries->filter(
            fn (string $query): bool => preg_match('/\bfrom\s+[`"]?users[`"]?\b/i', $query) === 1
        )->count());
    }
}
