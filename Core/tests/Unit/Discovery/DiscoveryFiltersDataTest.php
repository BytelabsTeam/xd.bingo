<?php

namespace Tests\Unit\Discovery;

use App\DTO\Discovery\DiscoveryFiltersData;
use PHPUnit\Framework\TestCase;

class DiscoveryFiltersDataTest extends TestCase
{
    public function test_fingerprint_stable_for_same_filters(): void
    {
        $a = new DiscoveryFiltersData(20, 30, 5);
        $b = new DiscoveryFiltersData(20, 30, 5);

        $this->assertSame($a->fingerprint(), $b->fingerprint());
        $this->assertFalse($a->isEmpty());
        $this->assertTrue($a->hasAgeFilter());
    }

    public function test_empty_fingerprint_is_none(): void
    {
        $empty = new DiscoveryFiltersData;
        $this->assertTrue($empty->isEmpty());
        $this->assertSame('none', $empty->fingerprint());
        $this->assertNull($empty->toArray());
    }

    public function test_from_stored_preferences(): void
    {
        $filters = DiscoveryFiltersData::fromStoredPreferences([
            'discovery_filters' => [
                'age_min' => 18,
                'age_max' => 40,
                'province_id' => 3,
                'city_id' => 12,
            ],
        ]);

        $this->assertSame(18, $filters->ageMin);
        $this->assertSame(40, $filters->ageMax);
        $this->assertSame(3, $filters->provinceId);
        $this->assertSame(12, $filters->cityId);
    }

    public function test_city_without_province_is_dropped(): void
    {
        $filters = DiscoveryFiltersData::fromArray([
            'city_id' => 12,
        ]);

        $this->assertNull($filters->cityId);
        $this->assertTrue($filters->isEmpty());
    }
}
