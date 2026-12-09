<?php

namespace App\Models;

use App\Enums\TruthOrDareCategoryCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TruthOrDareQuestionCategory extends Model
{
    protected $fillable = [
        'code',
        'name_en',
        'name_fa',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'code' => TruthOrDareCategoryCode::class,
            'is_active' => 'boolean',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(TruthOrDareQuestion::class, 'category_id');
    }
}
