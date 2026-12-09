<?php

namespace App\Services\Location;

use App\Contracts\Location\GeocodingClientInterface;
use App\DTO\Location\GeocodedPlace;

/**
 * No-op geocoder used when external geocoding is disabled.
 */
class NullGeocodingClient implements GeocodingClientInterface
{
    public function searchCity(string $query, ?string $countryHint = null): ?GeocodedPlace
    {
        return null;
    }
}
