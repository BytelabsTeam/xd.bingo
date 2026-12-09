<?php

namespace Tests\Unit;

use App\Support\JalaliCalendar;
use PHPUnit\Framework\TestCase;

class JalaliCalendarTest extends TestCase
{
    public function test_it_converts_jalali_parts_to_gregorian_date_string(): void
    {
        $this->assertSame(
            '2007-08-06',
            JalaliCalendar::gregorianDateStringFromJalaliParts(1386, 5, 15),
        );
    }

    public function test_it_converts_gregorian_date_string_to_jalali_parts(): void
    {
        $parts = JalaliCalendar::jalaliPartsFromGregorianDateString('2007-08-06');

        $this->assertSame(1386, $parts['year']);
        $this->assertSame(5, $parts['month']);
        $this->assertSame(15, $parts['day']);
    }
}
