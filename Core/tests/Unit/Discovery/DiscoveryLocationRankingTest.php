<?php

namespace Tests\Unit\Discovery;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Models\City;
use App\Models\Province;
use App\Models\User;
use App\Services\Discovery\DiscoveryService;
use Database\Seeders\IranLocationsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscoveryLocationRankingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->seed(IranLocationsSeeder::class);
    }

    /** @return list<int> */
    private function listIds(User $viewer): array
    {
        $page = app(DiscoveryService::class)->getListPage($viewer, 1);

        return array_column(json_decode(response()->json($page)->getContent(), true)['items'], 'id');
    }

    public function test_location_is_not_used_in_ordering(): void
    {
        $province = Province::query()->firstOrFail();
        $city = City::query()->where('province_id', $province->id)->firstOrFail();
        $otherCity = City::query()
            ->where('province_id', $province->id)
            ->where('id', '!=', $city->id)
            ->firstOrFail();
        $otherProvince = Province::query()->where('id', '!=', $province->id)->firstOrFail();

        $now = now();

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);

        $remote = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => $now,
            'province_id' => $otherProvince->id,
            'city_id' => null,
        ]);
        $remote->profilePhotos()->create([
            'storage_path' => 'profile-photos/remote.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $sameProvince = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => $now,
            'province_id' => $province->id,
            'city_id' => $otherCity->id,
        ]);
        $sameProvince->profilePhotos()->create([
            'storage_path' => 'profile-photos/province.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $sameCity = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'last_active_at' => $now,
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);
        $sameCity->profilePhotos()->create([
            'storage_path' => 'profile-photos/city.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);

        $ids = $this->listIds($viewer);
        $expectedById = collect([$remote->id, $sameProvince->id, $sameCity->id])->sort()->values()->all();

        $this->assertSame($expectedById, $ids);
        $this->assertNotSame(
            [$sameCity->id, $sameProvince->id, $remote->id],
            $ids,
            'Same-city members must not be forced to the front.',
        );
    }
}
