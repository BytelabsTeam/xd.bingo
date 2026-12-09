<?php

namespace App\Services\Location;

use App\Contracts\Location\GeocodingClientInterface;
use App\DTO\Location\GeocodedPlace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Forward-geocode city queries via the Nominatim (OpenStreetMap) search API.
 *
 * @see https://nominatim.org/release-docs/develop/api/Search/
 * @see https://operations.osmfoundation.org/policies/nominatim/
 */
class NominatimGeocodingClient implements GeocodingClientInterface
{
    /** @var list<string> */
    private const SETTLEMENT_TYPES = [
        'city',
        'town',
        'municipality',
        'village',
        'hamlet',
        'suburb',
        'neighbourhood',
        'quarter',
        'borough',
        'city_district',
    ];

    public function __construct(
        private readonly GeocodingDebugRecorder $debug,
    ) {}

    public function searchCity(string $query, ?string $countryHint = null): ?GeocodedPlace
    {
        $normalizedQuery = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        if ($normalizedQuery === '' || mb_strlen($normalizedQuery) < 2) {
            return null;
        }

        $hint = $countryHint !== null ? trim($countryHint) : null;
        $cacheKey = 'geocode:nominatim:v2:'.hash('sha256', mb_strtolower($normalizedQuery, 'UTF-8').'|'.mb_strtolower((string) $hint, 'UTF-8'));
        $ttl = max(60, (int) config('nahsenas.geocoding.cache_ttl_seconds', 604800));

        /** @var array{city_name: string, province_name: ?string, country_name: string, external_place_id: ?string, lat: ?float, lon: ?float}|false|null $cached */
        $cached = Cache::get($cacheKey);
        if ($cached === false) {
            $this->debug->record([
                'provider' => 'nominatim',
                'event' => 'cache_negative',
                'query' => $normalizedQuery,
                'country_hint' => $hint,
            ]);

            return null;
        }
        if (is_array($cached)) {
            $place = new GeocodedPlace(
                cityName: $cached['city_name'],
                countryName: $cached['country_name'],
                provinceName: $cached['province_name'],
                externalPlaceId: $cached['external_place_id'],
                latitude: $cached['lat'],
                longitude: $cached['lon'],
            );
            $this->debug->record([
                'provider' => 'nominatim',
                'event' => 'cache_hit',
                'query' => $normalizedQuery,
                'country_hint' => $hint,
                'mapped' => $this->placeToArray($place),
            ]);

            return $place;
        }

        try {
            $place = $this->fetchPlace($normalizedQuery, $hint);
        } catch (\Throwable $e) {
            Log::warning('geocoding.nominatim.unhandled', [
                'query' => $normalizedQuery,
                'error' => $e->getMessage(),
            ]);
            $this->debug->record([
                'provider' => 'nominatim',
                'event' => 'unhandled_error',
                'query' => $normalizedQuery,
                'country_hint' => $hint,
                'error' => $e->getMessage(),
            ]);
            Cache::put($cacheKey, false, 60);

            return null;
        }

        if ($place === null) {
            Cache::put($cacheKey, false, 60);

            return null;
        }

        Cache::put($cacheKey, [
            'city_name' => $place->cityName,
            'province_name' => $place->provinceName,
            'country_name' => $place->countryName,
            'external_place_id' => $place->externalPlaceId,
            'lat' => $place->latitude,
            'lon' => $place->longitude,
        ], $ttl);

        return $place;
    }

    private function fetchPlace(string $query, ?string $countryHint): ?GeocodedPlace
    {
        // Prefer bare place text in `q`; filter with countrycodes. Appending
        // ", ایران" to q often returns empty for informal Persian city names.
        $place = $this->requestSearch($query, $countryHint);
        if ($place !== null) {
            return $place;
        }

        // One retry without country filter (abroad city mis-labeled as Iran).
        if ($countryHint !== null && trim($countryHint) !== '') {
            return $this->requestSearch($query, null);
        }

        return null;
    }

    private function requestSearch(string $query, ?string $countryHint): ?GeocodedPlace
    {
        $baseUrl = rtrim((string) config('nahsenas.geocoding.nominatim.base_url', 'https://nominatim.openstreetmap.org'), '/');
        $userAgent = (string) config('nahsenas.geocoding.nominatim.user_agent', 'NahsenasOnboarding/1.0');
        $email = trim((string) config('nahsenas.geocoding.nominatim.email', ''));
        $timeout = max(1, (int) config('nahsenas.geocoding.nominatim.timeout_seconds', 3));
        $connectTimeout = max(1, min($timeout, (int) config('nahsenas.geocoding.nominatim.connect_timeout_seconds', 2)));

        $params = [
            'q' => $query,
            'format' => 'json',
            'addressdetails' => 1,
            'limit' => 5,
        ];

        $countryCode = $this->countryCodeHint($countryHint);
        if ($countryCode !== null) {
            $params['countrycodes'] = $countryCode;
        }

        if ($email !== '') {
            $params['email'] = $email;
        }

        try {
            $response = Http::withHeaders([
                'User-Agent' => $userAgent,
                'Accept' => 'application/json',
                'Accept-Language' => 'fa,en',
            ])
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($baseUrl.'/search', $params);
        } catch (\Throwable $e) {
            Log::warning('geocoding.nominatim.request_failed', [
                'query' => $query,
                'error' => $e->getMessage(),
            ]);
            $this->debug->record([
                'provider' => 'nominatim',
                'event' => 'request_failed',
                'query' => $query,
                'country_hint' => $countryHint,
                'request_params' => $params,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('geocoding.nominatim.bad_status', [
                'query' => $query,
                'status' => $response->status(),
            ]);
            $this->debug->record([
                'provider' => 'nominatim',
                'event' => 'bad_status',
                'query' => $query,
                'country_hint' => $countryHint,
                'request_params' => $params,
                'http_status' => $response->status(),
                'raw_body' => mb_substr((string) $response->body(), 0, 2000),
            ]);

            return null;
        }

        $rows = $response->json();
        if (! is_array($rows)) {
            $rows = [];
        }

        $mapped = null;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $place = $this->mapRow($row);
            if ($place !== null) {
                $mapped = $place;
                break;
            }
        }

        $this->debug->record([
            'provider' => 'nominatim',
            'event' => $mapped !== null ? 'http_hit' : 'http_empty',
            'query' => $query,
            'country_hint' => $countryHint,
            'request_url' => $baseUrl.'/search',
            'request_params' => $params,
            'http_status' => $response->status(),
            'raw_results' => $rows,
            'mapped' => $mapped !== null ? $this->placeToArray($mapped) : null,
        ]);

        return $mapped;
    }

    /** @param  array<string, mixed>  $row */
    private function mapRow(array $row): ?GeocodedPlace
    {
        $type = strtolower((string) ($row['type'] ?? $row['addresstype'] ?? ''));
        $class = strtolower((string) ($row['class'] ?? ''));

        $address = is_array($row['address'] ?? null) ? $row['address'] : [];
        $cityName = $this->firstNonEmptyString($address, [
            'city', 'town', 'municipality', 'village', 'hamlet', 'suburb', 'county',
        ]);

        $isSettlement = in_array($type, self::SETTLEMENT_TYPES, true)
            || ($class === 'place' && in_array($type, self::SETTLEMENT_TYPES, true))
            || ($class === 'boundary' && in_array($type, ['administrative', 'city', 'town'], true));

        // POI hits (shop, amenity, …) still help when address.city is present
        // (e.g. informal «اسلام سیتی» → shop in اسلامشهر).
        if (! $isSettlement && $cityName === null) {
            return null;
        }

        if ($cityName === null) {
            $display = trim((string) ($row['name'] ?? ''));
            if ($display === '') {
                $displayName = trim((string) ($row['display_name'] ?? ''));
                $display = $displayName !== '' ? trim(explode(',', $displayName)[0]) : '';
            }
            $cityName = $display !== '' ? $display : null;
        }

        if ($cityName === null || mb_strlen($cityName) < 2) {
            return null;
        }

        $countryName = $this->firstNonEmptyString($address, ['country']);
        if ($countryName === null) {
            return null;
        }

        $provinceName = $this->firstNonEmptyString($address, [
            'state', 'province', 'region', 'county', 'state_district',
        ]);

        $placeId = isset($row['place_id']) ? (string) $row['place_id'] : null;
        $lat = isset($row['lat']) && is_numeric($row['lat']) ? (float) $row['lat'] : null;
        $lon = isset($row['lon']) && is_numeric($row['lon']) ? (float) $row['lon'] : null;

        return new GeocodedPlace(
            cityName: $cityName,
            countryName: $countryName,
            provinceName: $provinceName,
            externalPlaceId: $placeId,
            latitude: $lat,
            longitude: $lon,
        );
    }

    /** @return array{city_name: string, province_name: ?string, country_name: string, external_place_id: ?string, lat: ?float, lon: ?float} */
    private function placeToArray(GeocodedPlace $place): array
    {
        return [
            'city_name' => $place->cityName,
            'province_name' => $place->provinceName,
            'country_name' => $place->countryName,
            'external_place_id' => $place->externalPlaceId,
            'lat' => $place->latitude,
            'lon' => $place->longitude,
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  list<string>  $keys
     */
    private function firstNonEmptyString(array $address, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function countryCodeHint(?string $countryHint): ?string
    {
        if ($countryHint === null || trim($countryHint) === '') {
            return null;
        }

        $normalized = mb_strtolower(trim($countryHint), 'UTF-8');
        $normalized = str_replace(['ي', 'ك'], ['ی', 'ک'], $normalized);

        return match (true) {
            in_array($normalized, ['ایران', 'iran', 'islamic republic of iran', 'ir'], true) => 'ir',
            in_array($normalized, ['united kingdom', 'uk', 'great britain', 'england', 'gb'], true) => 'gb',
            in_array($normalized, ['germany', 'deutschland', 'de', 'آلمان'], true) => 'de',
            in_array($normalized, ['united states', 'usa', 'us', 'america'], true) => 'us',
            in_array($normalized, ['turkey', 'türkiye', 'turkiye', 'ترکیه'], true) => 'tr',
            in_array($normalized, ['canada', 'ca', 'کانادا'], true) => 'ca',
            in_array($normalized, ['france', 'fr', 'فرانسه'], true) => 'fr',
            in_array($normalized, ['uae', 'united arab emirates', 'امارات'], true) => 'ae',
            default => null,
        };
    }
}
