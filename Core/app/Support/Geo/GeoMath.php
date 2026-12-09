<?php

namespace App\Support\Geo;

final class GeoMath
{
    /** Earth radius in kilometers. */
    private const EARTH_RADIUS_KM = 6371.0;

    public static function quantize(float $value, int $decimals = 3): float
    {
        $decimals = max(0, min(7, $decimals));

        return round($value, $decimals);
    }

    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $lat1Rad = deg2rad($lat1);
        $lat2Rad = deg2rad($lat2);
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos($lat1Rad) * cos($lat2Rad) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }
}
