<?php

namespace Tests\Unit\Services\Admin;

use App\Services\Admin\AdminMemberAnalyticsService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminMemberAnalyticsServiceTest extends TestCase
{
    public function test_percent_safe_division_by_zero(): void
    {
        $this->assertSame(0.0, AdminMemberAnalyticsService::percentSafe(5, 0));
        $this->assertSame(50.0, AdminMemberAnalyticsService::percentSafe(1, 2));
        $this->assertSame(33.3, AdminMemberAnalyticsService::percentSafe(1, 3));
    }

    #[DataProvider('genderBalanceProvider')]
    public function test_gender_balance_score(int $male, int $female, float $expected): void
    {
        $this->assertSame($expected, AdminMemberAnalyticsService::genderBalanceScore($male, $female));
    }

    /** @return array<string, array{int, int, float}> */
    public static function genderBalanceProvider(): array
    {
        return [
            'zero users' => [0, 0, 0.0],
            'all male' => [10, 0, 0.0],
            'all female' => [0, 5, 0.0],
            'equal' => [10, 10, 100.0],
            'half' => [10, 5, 50.0],
            'near balanced' => [10, 8, 80.0],
        ];
    }

    #[DataProvider('ageBucketProvider')]
    public function test_age_bucket_from_birth_date(?string $birthDate, string $expected): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-17'));

        $date = $birthDate !== null ? Carbon::parse($birthDate) : null;
        $this->assertSame($expected, AdminMemberAnalyticsService::ageBucketFromBirthDate($date));

        Carbon::setTestNow();
    }

    /** @return array<string, array{?string, string}> */
    public static function ageBucketProvider(): array
    {
        return [
            'null' => [null, 'unknown'],
            'under 16' => ['2015-01-01', 'under-16'],
            'exactly 15' => ['2011-07-17', 'under-16'],
            '16-18' => ['2009-01-01', '16-18'],
            'exactly 16' => ['2010-07-17', '16-18'],
            'exactly 17' => ['2009-07-17', '16-18'],
            '18-24' => ['2005-01-01', '18-24'],
            'exactly 18' => ['2008-07-17', '18-24'],
            '25-34' => ['1995-01-01', '25-34'],
            '35-44' => ['1985-01-01', '35-44'],
            '45+' => ['1975-01-01', '45+'],
            'exactly 24' => ['2002-07-17', '18-24'],
            'exactly 25' => ['2001-07-17', '25-34'],
        ];
    }

    public function test_profile_completeness_score(): void
    {
        $empty = [
            'display_name' => false,
            'gender' => false,
            'birth_date' => false,
            'location' => false,
            'bio' => false,
            'photo' => false,
            'self_tags' => false,
            'desired_tags' => false,
        ];
        $this->assertSame(0.0, AdminMemberAnalyticsService::profileCompletenessScore($empty));

        $half = array_merge($empty, [
            'display_name' => true,
            'gender' => true,
            'birth_date' => true,
            'location' => true,
        ]);
        $this->assertSame(50.0, AdminMemberAnalyticsService::profileCompletenessScore($half));

        $full = array_map(fn () => true, $empty);
        $this->assertSame(100.0, AdminMemberAnalyticsService::profileCompletenessScore($full));
    }

    public function test_median_number(): void
    {
        $this->assertNull(AdminMemberAnalyticsService::medianNumber([]));
        $this->assertSame(2.0, AdminMemberAnalyticsService::medianNumber([1, 2, 3]));
        $this->assertSame(2.5, AdminMemberAnalyticsService::medianNumber([1, 2, 3, 4]));
    }
}
