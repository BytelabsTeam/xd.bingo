<?php

namespace App\Models;

use App\Enums\RandomMatchFilterType as RandomMatchFilterTypeEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RandomMatchFilterType extends Model
{
    protected $table = 'random_match_filter_types';

    protected $fillable = ['code', 'label', 'is_billable'];

    protected function casts(): array
    {
        return [
            'code' => RandomMatchFilterTypeEnum::class,
            'is_billable' => 'boolean',
        ];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(RandomMatchFilterPrice::class, 'filter_type_id');
    }
}
