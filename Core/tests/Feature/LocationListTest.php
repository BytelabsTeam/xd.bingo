<?php

namespace Tests\Feature;

use App\Models\Province;
use Database\Seeders\IranLocationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocationListTest extends TestCase
{
    use RefreshDatabase;

    public function test_provinces_are_listed_and_cached(): void
    {
        $this->seed(IranLocationsSeeder::class);

        $response = $this->getJson('/api/location/provinces');

        $response->assertOk();
        $provinces = $response->json('data') ?? $response->json();
        $this->assertGreaterThan(30, count($provinces));
        $response->assertHeader('ETag');
        $response->assertHeader('Cache-Control');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/location/provinces')->assertOk();

        $provinceQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains(strtolower($query), 'provinces'))
            ->count();

        $this->assertSame(0, $provinceQueries);

        $province = Province::query()->first();
        $cityResponse = $this->getJson('/api/location/cities?province_id='.$province->id);
        $cityResponse->assertOk();
        $cities = $cityResponse->json('data') ?? $cityResponse->json();
        $this->assertNotEmpty($cities);
    }

    public function test_provinces_return_304_when_etag_matches(): void
    {
        $this->seed(IranLocationsSeeder::class);

        $first = $this->getJson('/api/location/provinces')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->getJson('/api/location/provinces', ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_provinces_use_read_model_store(): void
    {
        $this->seed(IranLocationsSeeder::class);

        $this->getJson('/api/location/provinces')->assertOk();

        $cached = Cache::store(config('nahsenas.read_model_store', 'redis'))->get('locations:provinces:all');

        $this->assertIsArray($cached);
        $this->assertArrayHasKey('payload', $cached);
        $this->assertArrayHasKey('etag', $cached);
        $this->assertNotEmpty($cached['payload']);
    }
}
