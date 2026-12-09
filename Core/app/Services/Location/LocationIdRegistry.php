<?php

namespace App\Services\Location;

use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use Illuminate\Support\Facades\Cache;

class LocationIdRegistry
{
    public function countryExists(int $countryId): bool
    {
        return in_array($countryId, $this->countryIds(), true);
    }

    public function provinceExists(int $provinceId): bool
    {
        return in_array($provinceId, $this->provinceIds(), true);
    }

    public function cityExists(int $cityId): bool
    {
        return in_array($cityId, $this->cityIds(), true);
    }

    /** @return list<int> */
    public function countryIds(): array
    {
        return $this->rememberIds($this->countryKey(), fn (): array => Country::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return list<int> */
    public function provinceIds(): array
    {
        return $this->rememberIds($this->provinceKey(), fn (): array => Province::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** @return list<int> */
    public function cityIds(): array
    {
        return $this->rememberIds($this->cityKey(), fn (): array => City::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function forget(): void
    {
        $store = $this->store();
        $store->forget($this->countryKey());
        $store->forget($this->provinceKey());
        $store->forget($this->cityKey());
    }

    /**
     * @param  callable(): list<int>  $builder
     * @return list<int>
     */
    private function rememberIds(string $key, callable $builder): array
    {
        $value = $this->store()->remember($key, $this->ttlSeconds(), $builder);

        return is_array($value) ? array_values(array_map('intval', $value)) : [];
    }

    private function countryKey(): string
    {
        return 'locations:country_ids';
    }

    private function provinceKey(): string
    {
        return 'locations:province_ids';
    }

    private function cityKey(): string
    {
        return 'locations:city_ids';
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
