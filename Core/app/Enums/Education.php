<?php

namespace App\Enums;

enum Education: string
{
    case HighSchool = 'HighSchool';
    case TradeTechSchool = 'TradeTechSchool';
    case InCollege = 'InCollege';
    case UndergraduateDegree = 'UndergraduateDegree';
    case InGradSchool = 'InGradSchool';
    case GraduateDegree = 'GraduateDegree';
    case PhdOrHigher = 'PhdOrHigher';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::HighSchool => 'دیپلم / دبیرستان',
            self::TradeTechSchool => 'هنرستان / فنی‌حرفه‌ای',
            self::InCollege => 'در حال تحصیل دانشگاهی',
            self::UndergraduateDegree => 'کارشناسی',
            self::InGradSchool => 'در حال تحصیلات تکمیلی',
            self::GraduateDegree => 'کارشناسی ارشد',
            self::PhdOrHigher => 'دکترا یا بالاتر',
        };
    }
}
