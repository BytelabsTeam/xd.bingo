<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TruthOrDareQuestion extends Model
{
    protected $fillable = [
        'category_id',
        'content_en',
        'content_fa',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TruthOrDareQuestionCategory::class, 'category_id');
    }

    public function contentForLocale(string $locale): string
    {
        return str_starts_with(strtolower($locale), 'fa')
            ? $this->content_fa
            : $this->content_en;
    }
}
