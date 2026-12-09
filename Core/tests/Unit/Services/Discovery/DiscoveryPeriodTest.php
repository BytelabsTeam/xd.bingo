<?php

namespace Tests\Unit\Services\Discovery;

use App\Services\Discovery\DiscoveryPeriod;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DiscoveryPeriodTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_period_key_changes_after_interval_elapses(): void
    {
        $period = new DiscoveryPeriod;

        Carbon::setTestNow(Carbon::parse('2026-07-14 10:00:00', 'UTC'));
        $first = $period->periodKey(30);

        Carbon::setTestNow(Carbon::parse('2026-07-14 10:31:00', 'UTC'));
        $second = $period->periodKey(30);

        $this->assertNotSame($first, $second);
    }

    public function test_refresh_in_seconds_counts_down_within_period(): void
    {
        $period = new DiscoveryPeriod;

        Carbon::setTestNow(Carbon::parse('2026-07-14 10:00:00', 'UTC'));
        $early = $period->refreshInSeconds(30);

        Carbon::setTestNow(Carbon::parse('2026-07-14 10:20:00', 'UTC'));
        $later = $period->refreshInSeconds(30);

        $this->assertGreaterThan($later, $early);
        $this->assertGreaterThan(0, $later);
    }
}
