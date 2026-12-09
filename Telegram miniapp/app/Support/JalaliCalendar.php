<?php

namespace App\Support;

final class JalaliCalendar
{
    /**
     * @return array{0: int, 1: int, 2: int} [year, month, day]
     */
    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4)
            - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400)
            + $gd + $gDaysInMonth[$gm - 1];
        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        $jm = $days < 186 ? 1 + intdiv($days, 31) : 7 + intdiv($days - 186, 30);
        $jd = 1 + ($days < 186 ? $days % 31 : ($days - 186) % 30);

        return [$jy, $jm, $jd];
    }

    /**
     * @return array{0: int, 1: int, 2: int} [year, month, day]
     */
    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        $jy -= 979;
        $jm -= 1;
        $jd -= 1;

        $jDayNo = (365 * $jy) + intdiv($jy, 33) * 8 + intdiv(($jy % 33) + 3, 4);
        for ($i = 0; $i < $jm; ++$i) {
            $jDayNo += $i < 6 ? 31 : 30;
        }
        $jDayNo += $jd;

        $gDayNo = $jDayNo + 79;

        $gy = 1600 + (400 * intdiv($gDayNo, 146097));
        $gDayNo %= 146097;

        $leap = true;
        if ($gDayNo >= 36525) {
            $gDayNo--;
            $gy += 100 * intdiv($gDayNo, 36524);
            $gDayNo %= 36524;
            if ($gDayNo >= 365) {
                $gDayNo++;
            } else {
                $leap = false;
            }
        }

        $gy += 4 * intdiv($gDayNo, 1461);
        $gDayNo %= 1461;

        if ($gDayNo >= 366) {
            $leap = false;
            $gDayNo--;
            $gy += intdiv($gDayNo, 365);
            $gDayNo %= 365;
        }

        $gDaysInMonth = [0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $gm = 0;
        for ($gm = 1; $gm <= 12 && $gDayNo >= $gDaysInMonth[$gm]; ++$gm) {
            $gDayNo -= $gDaysInMonth[$gm];
        }
        $gd = $gDayNo + 1;

        return [$gy, $gm, $gd];
    }

    public static function gregorianDateString(int $gy, int $gm, int $gd): string
    {
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    /**
     * @return array{year: ?int, month: ?int, day: ?int}
     */
    public static function jalaliPartsFromGregorianDateString(?string $birthDate): array
    {
        if (! is_string($birthDate) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $birthDate, $matches)) {
            return ['year' => null, 'month' => null, 'day' => null];
        }

        [$jy, $jm, $jd] = self::gregorianToJalali(
            (int) $matches[1],
            (int) $matches[2],
            (int) $matches[3],
        );

        return ['year' => $jy, 'month' => $jm, 'day' => $jd];
    }

    public static function gregorianDateStringFromJalaliParts(int $year, int $month, int $day): string
    {
        [$gy, $gm, $gd] = self::jalaliToGregorian($year, $month, $day);

        return self::gregorianDateString($gy, $gm, $gd);
    }
}
