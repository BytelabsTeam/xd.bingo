<?php

namespace App\DTO\Location;

final class GeocodedPlace
{
    public function __construct(
        public readonly string $cityName,
        public readonly string $countryName,
        public readonly ?string $provinceName = null,
        public readonly ?string $externalPlaceId = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
    ) {}
}
