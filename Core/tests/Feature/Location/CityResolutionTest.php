<?php

namespace Tests\Feature\Location;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Services\Location\CityResolutionService;
use App\Services\Location\NominatimGeocodingClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CityResolutionTest extends TestCase
{
    use RefreshDatabase;

    private function iranCountry(): Country
    {
        return Country::query()->firstOrCreate(
            ['slug' => 'iran'],
            ['name' => 'ایران', 'sort_order' => 1],
        );
    }

    public function test_resolves_existing_city_by_name(): void
    {
        $country = $this->iranCountry();
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran',
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city',
            'sort_order' => 1,
        ]);

        $resolved = app(CityResolutionService::class)->resolve('تهران', null, 'ایران');

        $this->assertSame($city->id, $resolved->id);
    }

    public function test_creates_city_when_province_is_known(): void
    {
        $country = $this->iranCountry();
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'فارس',
            'slug' => 'fars',
            'sort_order' => 1,
        ]);

        $resolved = app(CityResolutionService::class)->resolve('شهر جدید تست', 'فارس', 'ایران');

        $this->assertDatabaseHas('cities', [
            'id' => $resolved->id,
            'province_id' => $province->id,
            'name' => 'شهر جدید تست',
        ]);
    }

    public function test_resolves_and_creates_london_uk(): void
    {
        $resolved = app(CityResolutionService::class)->resolve('London', 'England', 'United Kingdom');

        $this->assertSame('London', $resolved->name);
        $this->assertDatabaseHas('countries', ['slug' => 'united-kingdom']);
        $this->assertDatabaseHas('provinces', ['name' => 'England']);
        $this->assertDatabaseHas('cities', ['name' => 'London']);
    }

    public function test_auto_creates_country_province_and_city_for_berlin(): void
    {
        $resolved = app(CityResolutionService::class)->resolve('Berlin', 'Berlin', 'Germany');

        $this->assertSame('Berlin', $resolved->name);
        $this->assertDatabaseHas('countries', ['slug' => 'germany']);
        $this->assertDatabaseHas('provinces', ['name' => 'Berlin']);
        $this->assertDatabaseHas('cities', ['name' => 'Berlin']);
    }

    public function test_resolve_from_ids_returns_existing_city(): void
    {
        $country = $this->iranCountry();
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'اصفهان',
            'slug' => 'isfahan',
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'اصفهان',
            'slug' => 'isfahan-city',
            'sort_order' => 1,
        ]);

        $resolved = app(CityResolutionService::class)->resolveFromIds($city->id, $province->id);

        $this->assertNotNull($resolved);
        $this->assertSame($city->id, $resolved->id);
    }

    public function test_find_candidate_uses_catalog_before_geocoder(): void
    {
        $country = $this->iranCountry();
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-candidate',
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'تهران',
            'slug' => 'tehran-city-candidate',
            'sort_order' => 1,
        ]);

        $candidate = app(CityResolutionService::class)->findCandidate('تهران', null, 'ایران');

        $this->assertNotNull($candidate);
        $this->assertSame('catalog', $candidate['source']);
        $this->assertSame($city->id, $candidate['city_id']);
    }

    public function test_find_candidate_falls_back_to_geocoder(): void
    {
        $candidate = app(CityResolutionService::class)->findCandidate('London', 'England', 'United Kingdom');

        $this->assertNotNull($candidate);
        $this->assertSame('geocode', $candidate['source']);
        $this->assertSame('London', $candidate['city_name']);
        $this->assertSame('United Kingdom', $candidate['country_name']);
    }

    public function test_find_candidate_rejects_unknown_place(): void
    {
        $candidate = app(CityResolutionService::class)->findCandidate('داشاق آباد', null, 'ایران');

        $this->assertNull($candidate);
    }

    public function test_find_candidate_fuzzy_matches_spoken_iran_city(): void
    {
        $country = $this->iranCountry();
        $province = Province::query()->create([
            'country_id' => $country->id,
            'name' => 'تهران',
            'slug' => 'tehran-fuzzy',
            'sort_order' => 1,
        ]);
        $city = City::query()->create([
            'province_id' => $province->id,
            'name' => 'اسلامشهر',
            'slug' => 'eslamshahr-fuzzy',
            'sort_order' => 1,
        ]);

        $candidate = app(CityResolutionService::class)->findCandidate('اسلام سیتی', null, 'ایران');

        $this->assertNotNull($candidate);
        $this->assertSame('catalog', $candidate['source']);
        $this->assertSame($city->id, $candidate['city_id']);
        $this->assertSame('اسلامشهر', $candidate['city_name']);
    }

    public function test_nominatim_client_maps_settlement_response(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([
                [
                    'place_id' => 123,
                    'lat' => '51.5074',
                    'lon' => '-0.1278',
                    'class' => 'place',
                    'type' => 'city',
                    'name' => 'London',
                    'display_name' => 'London, Greater London, England, United Kingdom',
                    'address' => [
                        'city' => 'London',
                        'state' => 'England',
                        'country' => 'United Kingdom',
                    ],
                ],
            ], 200),
        ]);

        $place = app(NominatimGeocodingClient::class)->searchCity('London, United Kingdom', 'United Kingdom');

        $this->assertNotNull($place);
        $this->assertSame('London', $place->cityName);
        $this->assertSame('England', $place->provinceName);
        $this->assertSame('United Kingdom', $place->countryName);
        $this->assertSame('123', $place->externalPlaceId);
    }

    public function test_nominatim_client_returns_null_for_empty_results(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([], 200),
        ]);

        $place = app(NominatimGeocodingClient::class)->searchCity('داشاق آباد', 'ایران');

        $this->assertNull($place);
    }
}
