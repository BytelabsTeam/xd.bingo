<?php

namespace Tests\Unit\Support\Geo;

use App\Support\Geo\GeoHash;
use App\Support\Geo\GeoMath;
use PHPUnit\Framework\TestCase;

class GeoHashTest extends TestCase
{
    public function test_encode_tehran_precision_six(): void
    {
        // Known geohash for Tehran approx (35.6892, 51.3890) at precision 6.
        $hash = GeoHash::encode(35.6892, 51.3890, 6);

        $this->assertSame(6, strlen($hash));
        $this->assertMatchesRegularExpression('/^[0-9bcdefghjkmnpqrstuvwxyz]+$/', $hash);
        $this->assertSame('tnke13', $hash);
    }

    public function test_quantize_rounds_to_three_decimals(): void
    {
        $this->assertSame(35.689, GeoMath::quantize(35.6892, 3));
        $this->assertSame(51.389, GeoMath::quantize(51.3890, 3));
    }

    public function test_distance_nearby_points(): void
    {
        $km = GeoMath::distanceKm(35.689, 51.389, 35.700, 51.389);

        $this->assertGreaterThan(1.0, $km);
        $this->assertLessThan(2.0, $km);
    }
}
