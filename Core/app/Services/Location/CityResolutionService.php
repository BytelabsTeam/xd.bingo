<?php

namespace App\Services\Location;

use App\Contracts\Location\GeocodingClientInterface;
use App\Exceptions\BusinessRuleException;
use App\Models\City;
use App\Models\Country;
use App\Models\Province;
use App\Support\ApiErrorCode;
use Illuminate\Support\Str;

class CityResolutionService
{
    private const DEFAULT_COUNTRY = 'ایران';

    public function __construct(
        private readonly GeocodingClientInterface $geocoder,
        private readonly GeocodingDebugRecorder $debug,
    ) {}

    public function resolve(string $cityName, ?string $provinceName = null, ?string $countryName = null): City
    {
        $normalizedCity = $this->normalize($cityName);
        $normalizedProvince = $provinceName !== null ? $this->normalize($provinceName) : null;
        $resolvedCountryName = $countryName !== null && trim($countryName) !== ''
            ? trim($countryName)
            : self::DEFAULT_COUNTRY;

        if ($normalizedCity === '' || mb_strlen($normalizedCity) < 2) {
            throw new BusinessRuleException(
                'Please enter a valid city name.',
                ApiErrorCode::LocationInvalidCity,
            );
        }

        $country = $this->findOrCreateCountry($resolvedCountryName);

        $city = $this->findCity($normalizedCity, $normalizedProvince, $country);
        if ($city !== null) {
            return $city;
        }

        $province = $this->findProvince($normalizedProvince ?? $normalizedCity, $country);
        if ($province === null && $normalizedProvince !== null) {
            $province = $this->findProvince($normalizedProvince, $country);
        }

        if ($province === null) {
            // For non-Iran cities without an explicit province, use the country name as the
            // province so we don't mistakenly store the city name as its own province.
            $isIran = $this->isIranCountry($country);
            $fallbackProvinceName = $provinceName !== null && trim($provinceName) !== ''
                ? trim($provinceName)
                : ($isIran ? trim($cityName) : $country->name);
            $province = $this->createProvince($fallbackProvinceName, $country);
        }

        return City::query()->create([
            'province_id' => $province->id,
            'name' => trim($cityName),
            'slug' => $this->uniqueCitySlug(trim($cityName), $province->id),
            'sort_order' => 999,
        ]);
    }

    public function resolveFromIds(?int $cityId, ?int $provinceId = null): ?City
    {
        if ($cityId !== null && $cityId > 0) {
            $city = City::query()
                ->with(['province.country'])
                ->find($cityId);

            if ($city !== null) {
                if ($provinceId !== null && $provinceId > 0 && $city->province_id !== $provinceId) {
                    return null;
                }

                return $city;
            }
        }

        return null;
    }

    /**
     * @return array{city_name: string, province_name?: string, country_name: string, city_id?: int, province_id?: int}
     */
    public function displayNamesForCity(City $city): array
    {
        $city->loadMissing('province.country');

        $result = [
            'city_name' => $city->name,
            'city_id' => $city->id,
            'province_id' => $city->province_id,
            'country_name' => $city->province?->country?->name ?? self::DEFAULT_COUNTRY,
        ];

        if ($city->province !== null) {
            $result['province_name'] = $city->province->name;
        }

        return $result;
    }

    /**
     * Resolve a confirmable location candidate: local catalog first, then geocoder.
     * Returns null when the place cannot be verified (do not confirm / create).
     *
     * @return array{
     *     city_name: string,
     *     province_name?: string,
     *     country_name: string,
     *     city_id?: int,
     *     province_id?: int,
     *     source: 'catalog'|'geocode',
     *     external_place_id?: string
     * }|null
     */
    public function findCandidate(string $cityName, ?string $provinceName = null, ?string $countryName = null): ?array
    {
        $trimmedCity = trim($cityName);
        if ($trimmedCity === '' || mb_strlen($trimmedCity) < 2) {
            return null;
        }

        $trimmedProvince = $provinceName !== null ? trim($provinceName) : '';
        $trimmedCountry = $countryName !== null && trim($countryName) !== ''
            ? trim($countryName)
            : self::DEFAULT_COUNTRY;

        $catalog = $this->lookupInCatalog(
            $trimmedCity,
            $trimmedProvince !== '' ? $trimmedProvince : null,
            $trimmedCountry,
        );
        if ($catalog !== null) {
            $this->debug->record([
                'stage' => 'catalog_hit',
                'input' => [
                    'city_name' => $trimmedCity,
                    'province_name' => $trimmedProvince !== '' ? $trimmedProvince : null,
                    'country_name' => $trimmedCountry,
                ],
                'candidate' => $catalog,
            ]);

            return array_merge($catalog, ['source' => 'catalog']);
        }

        $fuzzy = $this->lookupFuzzyInCatalog(
            $trimmedCity,
            $trimmedProvince !== '' ? $trimmedProvince : null,
            $trimmedCountry,
        );
        if ($fuzzy !== null) {
            $this->debug->record([
                'stage' => 'catalog_fuzzy_hit',
                'input' => [
                    'city_name' => $trimmedCity,
                    'province_name' => $trimmedProvince !== '' ? $trimmedProvince : null,
                    'country_name' => $trimmedCountry,
                ],
                'candidate' => $fuzzy,
            ]);

            return array_merge($fuzzy, ['source' => 'catalog']);
        }

        $this->debug->record([
            'stage' => 'catalog_miss',
            'input' => [
                'city_name' => $trimmedCity,
                'province_name' => $trimmedProvince !== '' ? $trimmedProvince : null,
                'country_name' => $trimmedCountry,
            ],
        ]);

        if (! $this->debug->geocodingEnabled()) {
            $this->debug->record(['stage' => 'geocoding_disabled']);

            return null;
        }

        // Query bare city (+ optional province). Country goes as countrycodes filter
        // inside the geocoder — appending ", ایران" to q often returns empty.
        $geocodeQuery = $trimmedProvince !== ''
            ? $trimmedCity.', '.$trimmedProvince
            : $trimmedCity;

        try {
            $geocoded = $this->geocoder->searchCity($geocodeQuery, $trimmedCountry);
        } catch (\Throwable $e) {
            $this->debug->record([
                'stage' => 'geocode_error',
                'error' => $e->getMessage(),
            ]);
            $geocoded = null;
        }

        if ($geocoded === null) {
            $this->debug->record([
                'stage' => 'geocode_miss',
                'input' => [
                    'city_name' => $trimmedCity,
                    'province_name' => $trimmedProvince !== '' ? $trimmedProvince : null,
                    'country_name' => $trimmedCountry,
                ],
            ]);

            return null;
        }

        // Prefer mapping geocoded names back onto an existing catalog row.
        $catalogAfterGeocode = $this->lookupInCatalog(
            $geocoded->cityName,
            $geocoded->provinceName,
            $geocoded->countryName,
        );
        if ($catalogAfterGeocode === null) {
            $catalogAfterGeocode = $this->lookupFuzzyInCatalog(
                $geocoded->cityName,
                $geocoded->provinceName,
                $geocoded->countryName,
            );
        }
        if ($catalogAfterGeocode !== null) {
            $this->debug->record([
                'stage' => 'geocode_mapped_to_catalog',
                'geocoded' => [
                    'city_name' => $geocoded->cityName,
                    'province_name' => $geocoded->provinceName,
                    'country_name' => $geocoded->countryName,
                    'external_place_id' => $geocoded->externalPlaceId,
                ],
                'candidate' => $catalogAfterGeocode,
            ]);

            return array_merge($catalogAfterGeocode, [
                'source' => 'catalog',
                'external_place_id' => $geocoded->externalPlaceId,
            ]);
        }

        $result = [
            'city_name' => $geocoded->cityName,
            'country_name' => $geocoded->countryName,
            'source' => 'geocode',
        ];

        if ($geocoded->provinceName !== null && $geocoded->provinceName !== '') {
            $result['province_name'] = $geocoded->provinceName;
        }

        if ($geocoded->externalPlaceId !== null && $geocoded->externalPlaceId !== '') {
            $result['external_place_id'] = $geocoded->externalPlaceId;
        }

        $this->debug->record([
            'stage' => 'geocode_hit',
            'candidate' => $result,
        ]);

        return $result;
    }

    /**
     * Resolve display names for confirmation UI without creating records.
     * Prefer {@see findCandidate()} for onboarding — this legacy helper still
     * returns the raw input when nothing matches (used by older call sites).
     *
     * @return array{city_name: string, province_name?: string, country_name: string, city_id?: int, province_id?: int}
     */
    public function lookupDisplayNames(string $cityName, ?string $provinceName = null, ?string $countryName = null): array
    {
        $candidate = $this->findCandidate($cityName, $provinceName, $countryName);
        if ($candidate !== null) {
            unset($candidate['source'], $candidate['external_place_id']);

            return $candidate;
        }

        $resolvedCountryName = $countryName !== null && trim($countryName) !== ''
            ? trim($countryName)
            : self::DEFAULT_COUNTRY;

        $result = [
            'city_name' => trim($cityName),
            'country_name' => $resolvedCountryName,
        ];

        if ($provinceName !== null && trim($provinceName) !== '') {
            $result['province_name'] = trim($provinceName);
        }

        return $result;
    }

    /**
     * @return array{city_name: string, province_name?: string, country_name: string, city_id?: int, province_id?: int}|null
     */
    private function lookupInCatalog(string $cityName, ?string $provinceName, string $countryName): ?array
    {
        $country = $this->findCountry($countryName);
        if ($country === null) {
            return null;
        }

        $normalizedProvince = $provinceName !== null ? $this->normalize($provinceName) : null;
        $city = $this->findCity($this->normalize($cityName), $normalizedProvince, $country);
        if ($city === null) {
            return null;
        }

        return $this->displayNamesForCity($city);
    }

    /**
     * @return array{city_name: string, province_name?: string, country_name: string, city_id?: int, province_id?: int}|null
     */
    private function lookupFuzzyInCatalog(string $cityName, ?string $provinceName, string $countryName): ?array
    {
        $country = $this->findCountry($countryName);
        if ($country === null) {
            return null;
        }

        $needle = $this->compactName($cityName);
        if ($needle === '' || mb_strlen($needle) < 3) {
            return null;
        }

        $normalizedProvince = $provinceName !== null ? $this->normalize($provinceName) : null;
        $query = City::query()
            ->with(['province.country'])
            ->whereHas('province', fn ($q) => $q->where('country_id', $country->id));

        if ($normalizedProvince !== null) {
            $province = $this->findProvince($normalizedProvince, $country);
            if ($province !== null) {
                $query->where('province_id', $province->id);
            }
        }

        $best = null;
        $bestPercent = 0.0;

        foreach ($query->get() as $city) {
            $candidate = $this->compactName($city->name);
            if ($candidate === '') {
                continue;
            }

            if (
                mb_strlen($needle) >= 3
                && (str_starts_with($candidate, $needle) || str_starts_with($needle, $candidate))
            ) {
                return $this->displayNamesForCity($city);
            }

            // «اسلام سیتی» compact ≈ اسلام vs اسلامشهر — similar_text helps.
            similar_text($needle, $candidate, $percent);
            if ($percent < 72.0) {
                continue;
            }

            if ($percent > $bestPercent) {
                $bestPercent = $percent;
                $best = $city;
            }
        }

        if ($best === null) {
            return null;
        }

        return $this->displayNamesForCity($best);
    }

    private function compactName(string $value): string
    {
        $normalized = $this->normalize($value);
        $normalized = str_replace([' ', '-', '_', '‌'], '', $normalized);
        // Drop common spoken suffixes that users invent (سیتی / city).
        $normalized = preg_replace('/(سیتی|city|town)$/u', '', $normalized) ?? $normalized;

        return $normalized;
    }

    private function findCountry(string $countryName): ?Country
    {
        $normalized = $this->normalize($countryName);

        $country = Country::query()->get()->first(
            fn (Country $row) => $this->normalize($row->name) === $normalized
        );

        if ($country !== null) {
            return $country;
        }

        foreach (Country::query()->get() as $row) {
            $rowNorm = $this->normalize($row->name);
            if (str_contains($rowNorm, $normalized) || str_contains($normalized, $rowNorm)) {
                return $row;
            }
        }

        return null;
    }

    private function findOrCreateCountry(string $countryName): Country
    {
        $existing = $this->findCountry($countryName);
        if ($existing !== null) {
            return $existing;
        }

        $slug = $this->uniqueCountrySlug($countryName);

        return Country::query()->create([
            'name' => trim($countryName),
            'slug' => $slug,
            'sort_order' => 999,
        ]);
    }

    private function findCity(string $normalizedCity, ?string $normalizedProvince, Country $country): ?City
    {
        $query = City::query()
            ->with('province')
            ->whereHas('province', fn ($q) => $q->where('country_id', $country->id));

        if ($normalizedProvince !== null) {
            $province = $this->findProvince($normalizedProvince, $country);
            if ($province !== null) {
                $query->where('province_id', $province->id);
            }
        }

        foreach ($query->get() as $city) {
            if ($this->normalize($city->name) === $normalizedCity) {
                return $city;
            }
        }

        foreach ($query->get() as $city) {
            $cityNorm = $this->normalize($city->name);
            if (str_contains($cityNorm, $normalizedCity) || str_contains($normalizedCity, $cityNorm)) {
                return $city;
            }
        }

        return null;
    }

    private function findProvince(?string $normalized, Country $country): ?Province
    {
        if ($normalized === null || $normalized === '') {
            return null;
        }

        $provinces = Province::query()->where('country_id', $country->id)->get();

        foreach ($provinces as $province) {
            if ($this->normalize($province->name) === $normalized) {
                return $province;
            }
        }

        foreach ($provinces as $province) {
            $provinceNorm = $this->normalize($province->name);
            if (str_contains($provinceNorm, $normalized) || str_contains($normalized, $provinceNorm)) {
                return $province;
            }
        }

        return null;
    }

    private function createProvince(string $provinceName, Country $country): Province
    {
        $baseSlug = Str::slug($country->slug.'-'.$provinceName);
        if ($baseSlug === '') {
            $baseSlug = $country->slug.'-province';
        }

        $slug = $baseSlug;
        $suffix = 1;

        while (Province::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return Province::query()->create([
            'country_id' => $country->id,
            'name' => trim($provinceName),
            'slug' => $slug,
            'sort_order' => 999,
        ]);
    }

    private function isIranCountry(Country $country): bool
    {
        return $this->isIranName($country->name) || $country->slug === 'iran';
    }

    private function isIranName(string $countryName): bool
    {
        return in_array($this->normalize($countryName), ['ایران', 'iran'], true);
    }

    private function normalize(string $value): string
    {
        $value = trim($value);
        $value = str_replace(['ي', 'ك', 'ۀ', 'ة'], ['ی', 'ک', 'ه', 'ه'], $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return mb_strtolower($value, 'UTF-8');
    }

    private function uniqueCountrySlug(string $countryName): string
    {
        if ($this->isIranName($countryName)) {
            $base = 'iran';
        } else {
            $base = Str::slug($countryName);
            if ($base === '') {
                $base = 'country';
            }
        }

        $slug = $base;
        $suffix = 1;

        while (Country::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function uniqueCitySlug(string $cityName, int $provinceId): string
    {
        $base = Str::slug($cityName);
        if ($base === '') {
            $base = 'city';
        }

        $slug = $base;
        $suffix = 1;

        while (City::query()->where('province_id', $provinceId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
