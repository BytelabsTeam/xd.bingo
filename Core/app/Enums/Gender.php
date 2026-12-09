<?php

namespace App\Enums;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

enum Gender: string
{
    case Male = 'Male';
    case Female = 'Female';
    case Other = 'Other';

    public function oppositeForPartnerAppearance(): ?self
    {
        return match ($this) {
            self::Male => self::Female,
            self::Female => self::Male,
            self::Other => null,
        };
    }

    /**
     * Whether this member may be shown to the viewer in discovery / AI Match lists.
     * Same rule as random match without filters: never the same gender; null genders excluded.
     */
    public function isVisibleTo(?Gender $viewerGender): bool
    {
        if ($viewerGender === null) {
            return false;
        }

        return $this !== $viewerGender;
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public static function applyExcludeSameGender(
        EloquentBuilder|QueryBuilder $query,
        ?Gender $viewerGender,
        string $column,
    ): void {
        if ($viewerGender === null) {
            return;
        }

        $query->where($column, '!=', $viewerGender->value)->whereNotNull($column);
    }
}
