<?php

namespace Tests\Feature\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use App\Services\Admin\AdminProvinceCatalogService;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Laravel\Sanctum\Sanctum;
use Mockery;

class AdminProvincesTest extends AdminTestCase
{
    private Country $country;

    private Country $otherCountry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = Country::query()->create([
            'name' => 'ایران',
            'slug' => 'iran-admin-provinces',
            'sort_order' => 1,
        ]);
        $this->otherCountry = Country::query()->create([
            'name' => 'Turkey',
            'slug' => 'turkey-admin-provinces',
            'sort_order' => 2,
        ]);
    }

    public function test_non_admin_cannot_list_provinces(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/provinces')->assertForbidden();
    }

    public function test_admin_can_list_filter_search_and_see_counts(): void
    {
        $this->actingAsAdmin();

        $tehran = Province::query()->create([
            'country_id' => $this->country->id,
            'name' => 'تهران',
            'slug' => 'tehran-admin-p',
            'sort_order' => 1,
        ]);
        $aiProvince = Province::query()->create([
            'country_id' => $this->country->id,
            'name' => 'استان جعلی',
            'slug' => 'fake-ai-p',
            'sort_order' => AdminProvinceCatalogService::AI_CREATED_SORT_ORDER,
        ]);
        Province::query()->create([
            'country_id' => $this->otherCountry->id,
            'name' => 'Istanbul',
            'slug' => 'istanbul-admin-p',
            'sort_order' => 1,
        ]);

        $city = City::query()->create([
            'province_id' => $tehran->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-p',
            'sort_order' => 1,
        ]);
        User::factory()->create([
            'province_id' => $tehran->id,
            'city_id' => $city->id,
        ]);

        $list = $this->getJson('/api/admin/provinces?country_id='.$this->country->id)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'name',
                        'slug',
                        'country_id',
                        'country',
                        'sort_order',
                        'city_count',
                        'user_count',
                        'is_ai_created',
                        'created_at',
                    ],
                ],
                'meta',
            ]);

        $names = collect($list->json('data'))->pluck('name')->all();
        $this->assertContains('تهران', $names);
        $this->assertContains('استان جعلی', $names);
        $this->assertNotContains('Istanbul', $names);

        $tehranRow = collect($list->json('data'))->firstWhere('id', $tehran->id);
        $this->assertSame(1, $tehranRow['city_count']);
        $this->assertSame(1, $tehranRow['user_count']);
        $this->assertFalse($tehranRow['is_ai_created']);

        $this->getJson('/api/admin/provinces?search=جعلی')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $aiProvince->id);

        $aiList = $this->getJson('/api/admin/provinces?ai_created=1')
            ->assertOk();
        $this->assertSame([$aiProvince->id], collect($aiList->json('data'))->pluck('id')->all());
    }

    public function test_admin_can_create_and_update_province(): void
    {
        $this->actingAsAdmin();

        $created = $this->postJson('/api/admin/provinces', [
            'country_id' => $this->country->id,
            'name' => 'فارس',
            'sort_order' => 5,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'فارس')
            ->assertJsonPath('data.country_id', $this->country->id)
            ->assertJsonPath('data.sort_order', 5)
            ->assertJsonPath('data.city_count', 0)
            ->assertJsonPath('data.user_count', 0);

        $id = (int) $created->json('data.id');
        $this->assertNotEmpty($created->json('data.slug'));

        $this->postJson('/api/admin/provinces', [
            'country_id' => $this->country->id,
            'name' => 'فارس',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminProvinceDuplicateName->value);

        $this->putJson("/api/admin/provinces/{$id}", [
            'name' => 'استان فارس',
            'sort_order' => 999,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'استان فارس')
            ->assertJsonPath('data.sort_order', 999)
            ->assertJsonPath('data.is_ai_created', true);

        $this->assertDatabaseHas('provinces', [
            'id' => $id,
            'name' => 'استان فارس',
            'sort_order' => 999,
        ]);
    }

    public function test_delete_province_cascades_cities_and_nulls_user_fks(): void
    {
        $this->actingAsAdmin();

        $province = Province::query()->create([
            'country_id' => $this->country->id,
            'name' => 'موقت',
            'slug' => 'temp-province',
            'sort_order' => 999,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'شهر موقت',
            'slug' => 'temp-city-cascade',
            'sort_order' => 999,
        ]);
        $user = User::factory()->create([
            'province_id' => $province->id,
            'city_id' => $city->id,
        ]);

        $this->deleteJson("/api/admin/provinces/{$province->id}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('provinces', ['id' => $province->id]);
        $this->assertDatabaseMissing('cities', ['id' => $city->id]);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'province_id' => null,
            'city_id' => null,
        ]);
    }

    public function test_mutations_forget_location_cache(): void
    {
        $locations = Mockery::mock(LocationService::class);
        $locations->shouldReceive('forgetAll')->once();
        $this->app->instance(LocationService::class, $locations);

        $this->actingAsAdmin();

        $this->postJson('/api/admin/provinces', [
            'country_id' => $this->country->id,
            'name' => 'Cached Province',
        ])->assertCreated();
    }
}
