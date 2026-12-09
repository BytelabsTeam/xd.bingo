<?php

namespace Tests\Feature\Admin;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Models\User;
use App\Services\Admin\AdminCityCatalogService;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Laravel\Sanctum\Sanctum;
use Mockery;

class AdminCitiesTest extends AdminTestCase
{
    private Country $country;

    private Province $province;

    private Province $otherProvince;

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = Country::query()->create([
            'name' => 'ایران',
            'slug' => 'iran-admin-cities',
            'sort_order' => 1,
        ]);
        $this->province = Province::query()->create([
            'country_id' => $this->country->id,
            'name' => 'تهران',
            'slug' => 'tehran-admin-cities',
            'sort_order' => 1,
        ]);
        $this->otherProvince = Province::query()->create([
            'country_id' => $this->country->id,
            'name' => 'اصفهان',
            'slug' => 'isfahan-admin-cities',
            'sort_order' => 2,
        ]);
    }

    public function test_non_admin_cannot_list_cities(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/cities')->assertForbidden();
    }

    public function test_admin_can_list_filter_search_and_see_user_count(): void
    {
        $this->actingAsAdmin();

        $tehran = City::query()->create([
            'province_id' => $this->province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city',
            'sort_order' => 1,
        ]);
        $aiCity = City::query()->create([
            'province_id' => $this->province->id,
            'name' => 'داشاق آباد',
            'slug' => 'invalid-ai',
            'sort_order' => AdminCityCatalogService::AI_CREATED_SORT_ORDER,
        ]);
        City::query()->create([
            'province_id' => $this->otherProvince->id,
            'name' => 'اصفهان',
            'slug' => 'isfahan-city',
            'sort_order' => 1,
        ]);

        User::factory()->create([
            'province_id' => $this->province->id,
            'city_id' => $tehran->id,
        ]);

        $list = $this->getJson('/api/admin/cities?province_id='.$this->province->id)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'name',
                        'slug',
                        'province_id',
                        'province',
                        'country',
                        'sort_order',
                        'user_count',
                        'is_ai_created',
                        'latitude',
                        'longitude',
                        'created_at',
                    ],
                ],
                'meta',
            ]);

        $names = collect($list->json('data'))->pluck('name')->all();
        $this->assertContains('تهران', $names);
        $this->assertContains('داشاق آباد', $names);
        $this->assertNotContains('اصفهان', $names);

        $tehranRow = collect($list->json('data'))->firstWhere('id', $tehran->id);
        $this->assertSame(1, $tehranRow['user_count']);
        $this->assertFalse($tehranRow['is_ai_created']);
        $this->assertSame('تهران', $tehranRow['province']['name']);
        $this->assertSame('ایران', $tehranRow['country']['name']);

        $this->getJson('/api/admin/cities?search=داشاق')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'داشاق آباد');

        $aiList = $this->getJson('/api/admin/cities?ai_created=1')
            ->assertOk();
        $this->assertSame([$aiCity->id], collect($aiList->json('data'))->pluck('id')->all());
        $this->assertTrue($aiList->json('data.0.is_ai_created'));

        $this->getJson('/api/admin/cities?country_id='.$this->country->id)
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_admin_can_create_and_update_city(): void
    {
        $this->actingAsAdmin();

        $created = $this->postJson('/api/admin/cities', [
            'province_id' => $this->province->id,
            'name' => 'ری',
            'latitude' => 35.6,
            'longitude' => 51.4,
            'sort_order' => 10,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'ری')
            ->assertJsonPath('data.province_id', $this->province->id)
            ->assertJsonPath('data.sort_order', 10)
            ->assertJsonPath('data.user_count', 0)
            ->assertJsonPath('data.is_ai_created', false);

        $id = (int) $created->json('data.id');
        $this->assertNotEmpty($created->json('data.slug'));
        $this->assertEqualsWithDelta(35.6, (float) $created->json('data.latitude'), 0.0001);

        $this->postJson('/api/admin/cities', [
            'province_id' => $this->province->id,
            'name' => 'ری',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminCityDuplicateName->value);

        $this->putJson("/api/admin/cities/{$id}", [
            'name' => 'شهرری',
            'sort_order' => 999,
            'latitude' => null,
            'longitude' => 51.5,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'شهرری')
            ->assertJsonPath('data.sort_order', 999)
            ->assertJsonPath('data.is_ai_created', true)
            ->assertJsonPath('data.latitude', null);

        $this->assertDatabaseHas('cities', [
            'id' => $id,
            'name' => 'شهرری',
            'sort_order' => 999,
        ]);
    }

    public function test_delete_city_nulls_user_city_id(): void
    {
        $this->actingAsAdmin();

        $city = City::query()->create([
            'province_id' => $this->province->id,
            'name' => 'موقت',
            'slug' => 'temp-city',
            'sort_order' => 999,
        ]);
        $user = User::factory()->create([
            'province_id' => $this->province->id,
            'city_id' => $city->id,
        ]);

        $this->deleteJson("/api/admin/cities/{$city->id}")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('cities', ['id' => $city->id]);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'city_id' => null,
            'province_id' => $this->province->id,
        ]);
    }

    public function test_mutations_forget_location_cache(): void
    {
        $locations = Mockery::mock(LocationService::class);
        $locations->shouldReceive('forgetAll')->once();
        $this->app->instance(LocationService::class, $locations);

        $this->actingAsAdmin();

        $this->postJson('/api/admin/cities', [
            'province_id' => $this->province->id,
            'name' => 'Cached City',
        ])->assertCreated();
    }

    public function test_location_options_list_countries_and_provinces(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/location-options/countries')
            ->assertOk()
            ->assertJsonFragment(['name' => 'ایران', 'slug' => 'iran-admin-cities']);

        $provinces = $this->getJson('/api/admin/location-options/provinces?country_id='.$this->country->id)
            ->assertOk();
        $names = collect($provinces->json('data') ?? $provinces->json())->pluck('name')->all();
        $this->assertContains('تهران', $names);
        $this->assertContains('اصفهان', $names);
    }
}
