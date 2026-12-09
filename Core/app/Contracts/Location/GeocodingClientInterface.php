<?php

namespace App\Contracts\Location;

use App\DTO\Location\GeocodedPlace;

interface GeocodingClientInterface
{
    /**
     * Resolve a free-text place query to a city-level place, or null if unknown.
     */
    public function searchCity(string $query, ?string $countryHint = null): ?GeocodedPlace;
}
