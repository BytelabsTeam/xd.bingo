<?php

namespace Tests\Support;

use App\Contracts\Location\GeocodingClientInterface;
use App\DTO\Location\GeocodedPlace;
use App\Services\Location\GeocodingDebugRecorder;

/**
 * Deterministic geocoder for feature/unit tests (no HTTP).
 */
class StubGeocodingClient implements GeocodingClientInterface
{
    public function searchCity(string $query, ?string $countryHint = null): ?GeocodedPlace
    {
        $normalized = mb_strtolower(trim($query), 'UTF-8');
        $normalized = str_replace(['ي', 'ك'], ['ی', 'ک'], $normalized);

        $place = null;

        if (str_contains($normalized, 'london')) {
            $place = new GeocodedPlace(
                cityName: 'London',
                countryName: 'United Kingdom',
                provinceName: 'England',
                externalPlaceId: 'stub-london',
            );
        } elseif (str_contains($normalized, 'berlin')) {
            $place = new GeocodedPlace(
                cityName: 'Berlin',
                countryName: 'Germany',
                provinceName: 'Berlin',
                externalPlaceId: 'stub-berlin',
            );
        } elseif (str_contains($normalized, 'شیراز') || str_contains($normalized, 'shiraz')) {
            $place = new GeocodedPlace(
                cityName: 'شیراز',
                countryName: 'ایران',
                provinceName: 'فارس',
                externalPlaceId: 'stub-shiraz',
            );
        } elseif (str_contains($normalized, 'تهران') || str_contains($normalized, 'tehran')) {
            $place = new GeocodedPlace(
                cityName: 'تهران',
                countryName: 'ایران',
                provinceName: 'تهران',
                externalPlaceId: 'stub-tehran',
            );
        }

        app(GeocodingDebugRecorder::class)->record([
            'provider' => 'stub',
            'event' => $place !== null ? 'stub_hit' : 'stub_miss',
            'query' => $query,
            'country_hint' => $countryHint,
            'mapped' => $place !== null ? [
                'city_name' => $place->cityName,
                'province_name' => $place->provinceName,
                'country_name' => $place->countryName,
                'external_place_id' => $place->externalPlaceId,
            ] : null,
        ]);

        return $place;
    }
}
