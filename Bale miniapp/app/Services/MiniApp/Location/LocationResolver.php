<?php

namespace App\Services\MiniApp\Location;

use App\Contracts\Core\ProfileClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;

class LocationResolver
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $provincesById = null;

    /** @var array<int, array<int, array<string, mixed>>> */
    private array $citiesByProvince = [];

    public function __construct(
        private readonly ProfileClientInterface $profile,
        private readonly MemberResponseMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function enrichProfile(array $profile): array
    {
        $profile['province'] = $this->resolveProvinceField($profile);
        $profile['city'] = $this->resolveCityField($profile);

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>|null
     */
    protected function resolveProvinceField(array $profile): ?array
    {
        $province = $profile['province'] ?? null;

        if (is_string($province) && $province !== '') {
            return [
                'name_fa' => $province,
                'name_en' => '',
            ];
        }

        if (is_array($province) && $province !== []) {
            return $province;
        }

        $provinceId = (int) ($profile['province_id'] ?? 0);
        if ($provinceId <= 0) {
            return null;
        }

        return $this->findProvince($provinceId);
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>|null
     */
    protected function resolveCityField(array $profile): ?array
    {
        $city = $profile['city'] ?? null;

        if (is_string($city) && $city !== '') {
            return [
                'name_fa' => $city,
                'name_en' => '',
            ];
        }

        if (is_array($city) && $city !== []) {
            return $city;
        }

        $provinceId = (int) ($profile['province_id'] ?? 0);
        $cityId = (int) ($profile['city_id'] ?? 0);
        if ($provinceId <= 0 || $cityId <= 0) {
            return null;
        }

        return $this->findCity($provinceId, $cityId);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findProvince(int $provinceId): ?array
    {
        $this->loadProvinces();

        $province = $this->provincesById[$provinceId] ?? null;

        return is_array($province) ? $province : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findCity(int $provinceId, int $cityId): ?array
    {
        if (! isset($this->citiesByProvince[$provinceId])) {
            $response = $this->profile->listCities($provinceId);
            $extracted = $this->mapper->extractPaginatedList(is_array($response) ? $response : []);
            $mapped = $this->mapper->mapCities($extracted['items']);
            $this->citiesByProvince[$provinceId] = [];

            foreach ($mapped['cities'] ?? [] as $city) {
                if (! is_array($city)) {
                    continue;
                }
                $id = (int) ($city['id'] ?? 0);
                if ($id > 0) {
                    $this->citiesByProvince[$provinceId][$id] = $city;
                }
            }
        }

        return $this->citiesByProvince[$provinceId][$cityId] ?? null;
    }

    protected function loadProvinces(): void
    {
        if ($this->provincesById !== null) {
            return;
        }

        $response = $this->profile->listProvinces();
        $extracted = $this->mapper->extractPaginatedList(is_array($response) ? $response : []);
        $mapped = $this->mapper->mapProvinces($extracted['items']);

        $this->provincesById = [];
        foreach ($mapped['provinces'] ?? [] as $province) {
            if (! is_array($province)) {
                continue;
            }
            $id = (int) ($province['id'] ?? 0);
            if ($id > 0) {
                $this->provincesById[$id] = $province;
            }
        }
    }
}
