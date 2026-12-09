<?php

namespace Tests\Unit\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Services\Admin\AdminCityCatalogService;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AdminCityCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminCityCatalogService $catalog;

    private Province $province;

    protected function setUp(): void
    {
        parent::setUp();

        $locations = Mockery::mock(LocationService::class);
        $locations->shouldReceive('forgetAll')->byDefault();
        $this->catalog = new AdminCityCatalogService($locations);

        $country = Country::query()->create([
            'name' => 'ایران',
            'slug' => 'iran-unit-cities',
            'sort_order' => 1,
        ]);
        $this->province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-unit-cities',
            'sort_order' => 1,
        ]);
    }

    public function test_create_trims_name_and_builds_unique_slug(): void
    {
        $first = $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => '  New City  ',
        ]);

        $this->assertSame('New City', $first->name);
        $this->assertSame('new-city', $first->slug);

        $second = $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'New City Two',
        ]);
        $this->assertSame('new-city-two', $second->slug);

        // Collision: force a taken slug base by creating a row with slug new-city-extra,
        // then create a city whose slug would collide with an existing exact slug.
        City::query()->create([
            'province_id' => $this->province->id,
            'name' => 'Dup Base',
            'slug' => 'dup-base',
            'sort_order' => 0,
        ]);

        $colliding = $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'Dup Base Name',
        ]);
        // name "Dup Base Name" → slug dup-base-name (no collision with dup-base)
        $this->assertSame('dup-base-name', $colliding->slug);

        City::query()->create([
            'province_id' => $this->province->id,
            'name' => 'Taken',
            'slug' => 'alpha',
            'sort_order' => 0,
        ]);
        $suffix = $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'Alpha',
        ]);
        $this->assertSame('alpha-1', $suffix->slug);
    }

    public function test_rename_regenerates_slug_and_duplicate_throws(): void
    {
        $city = $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'Alpha',
        ]);
        $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'Beta',
        ]);

        $renamed = $this->catalog->update($city, ['name' => 'Gamma']);
        $this->assertSame('Gamma', $renamed->name);
        $this->assertSame('gamma', $renamed->slug);

        try {
            $this->catalog->create([
                'province_id' => $this->province->id,
                'name' => 'beta',
            ]);
            $this->fail('Expected duplicate name exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AdminCityDuplicateName->value, $e->errorCode);
        }
    }

    public function test_persian_ye_normalization_blocks_duplicates(): void
    {
        $this->catalog->create([
            'province_id' => $this->province->id,
            'name' => 'ری',
        ]);

        try {
            $this->catalog->create([
                'province_id' => $this->province->id,
                'name' => 'ري', // Arabic yeh
            ]);
            $this->fail('Expected duplicate name exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AdminCityDuplicateName->value, $e->errorCode);
        }
    }
}
