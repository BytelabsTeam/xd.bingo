<?php

namespace Tests\Unit\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Models\Country;
use App\Services\Admin\AdminProvinceCatalogService;
use App\Services\Location\LocationService;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AdminProvinceCatalogServiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminProvinceCatalogService $catalog;

    private Country $country;

    protected function setUp(): void
    {
        parent::setUp();

        $locations = Mockery::mock(LocationService::class);
        $locations->shouldReceive('forgetAll')->byDefault();
        $this->catalog = new AdminProvinceCatalogService($locations);

        $this->country = Country::query()->create([
            'name' => 'ایران',
            'slug' => 'iran-unit-provinces',
            'sort_order' => 1,
        ]);
    }

    public function test_create_trims_name_and_builds_slug_from_country(): void
    {
        $province = $this->catalog->create([
            'country_id' => $this->country->id,
            'name' => '  فارس  ',
        ]);

        $this->assertSame('فارس', $province->name);
        $this->assertStringContainsString('iran-unit-provinces', $province->slug);
    }

    public function test_duplicate_name_in_country_throws(): void
    {
        $this->catalog->create([
            'country_id' => $this->country->id,
            'name' => 'تهران',
        ]);

        try {
            $this->catalog->create([
                'country_id' => $this->country->id,
                'name' => 'تهران',
            ]);
            $this->fail('Expected duplicate name exception');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AdminProvinceDuplicateName->value, $e->errorCode);
        }
    }

    public function test_same_name_allowed_in_different_countries(): void
    {
        $other = Country::query()->create([
            'name' => 'Other',
            'slug' => 'other-unit-provinces',
            'sort_order' => 2,
        ]);

        $this->catalog->create([
            'country_id' => $this->country->id,
            'name' => 'Central',
        ]);

        $second = $this->catalog->create([
            'country_id' => $other->id,
            'name' => 'Central',
        ]);

        $this->assertSame('Central', $second->name);
        $this->assertSame($other->id, $second->country_id);
    }
}
