<?php

namespace App\Services\Location;

use App\Http\Resources\CityResource;
use App\Http\Resources\CountryResource;
use App\Http\Resources\ProvinceResource;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use Illuminate\Support\Facades\Cache;

class LocationService
{
    /**
     * @return array{payload: list<array<string, mixed>>, etag: string, ttl: int}
     */
    public function listCountries(): array
    {
        return $this->remember('locations:countries', function (): array {
            $countries = Country::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            return CountryResource::collection($countries)->resolve();
        });
    }

    /**
     * @return array{payload: list<array<string, mixed>>, etag: string, ttl: int}
     */
    public function listProvinces(?int $countryId = null): array
    {
        $cacheKey = 'locations:provinces:'.($countryId ?? 'all');

        return $this->remember($cacheKey, function () use ($countryId): array {
            $query = Province::query()
                ->with('country')
                ->orderBy('sort_order')
                ->orderBy('name');

            if ($countryId !== null) {
                $query->where('country_id', $countryId);
            }

            return ProvinceResource::collection($query->get())->resolve();
        });
    }

    /**
     * @return array{payload: list<array<string, mixed>>, etag: string, ttl: int}
     */
    public function listCities(int $provinceId): array
    {
        $cacheKey = "locations:cities:{$provinceId}";

        return $this->remember($cacheKey, function () use ($provinceId): array {
            $cities = City::query()
                ->where('province_id', $provinceId)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            return CityResource::collection($cities)->resolve();
        });
    }

    public function forgetAll(): void
    {
        $store = $this->store();
        $store->forget('locations:countries');

        foreach (array_merge(['all'], Province::query()->pluck('country_id')->unique()->all()) as $countryKey) {
            $store->forget('locations:provinces:'.$countryKey);
        }

        foreach (Province::query()->pluck('id') as $provinceId) {
            $store->forget("locations:cities:{$provinceId}");
        }

        app(LocationIdRegistry::class)->forget();
    }

    /**
     * @param  callable(): list<array<string, mixed>>  $builder
     * @return array{payload: list<array<string, mixed>>, etag: string, ttl: int}
     */
    private function remember(string $cacheKey, callable $builder): array
    {
        $ttl = $this->ttlSeconds();
        /** @var array{payload: list<array<string, mixed>>, etag: string}|null $cached */
        $cached = $this->store()->get($cacheKey);

        if (is_array($cached) && isset($cached['payload'], $cached['etag']) && is_array($cached['payload'])) {
            return [
                'payload' => $cached['payload'],
                'etag' => (string) $cached['etag'],
                'ttl' => $ttl,
            ];
        }

        // Legacy bare-array cache entries from earlier deploys.
        if (is_array($cached) && array_is_list($cached)) {
            $etag = $this->etagFor($cached);
            $this->store()->put($cacheKey, ['payload' => $cached, 'etag' => $etag], $ttl);

            return [
                'payload' => $cached,
                'etag' => $etag,
                'ttl' => $ttl,
            ];
        }

        $payload = $builder();
        $etag = $this->etagFor($payload);
        $this->store()->put($cacheKey, ['payload' => $payload, 'etag' => $etag], $ttl);

        return [
            'payload' => $payload,
            'etag' => $etag,
            'ttl' => $ttl,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $payload
     */
    private function etagFor(array $payload): string
    {
        return '"'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)).'"';
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.location_cache_ttl', 86400);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
