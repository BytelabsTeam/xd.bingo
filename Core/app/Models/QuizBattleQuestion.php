<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizBattleQuestion extends Model
{
    protected $fillable = [
        'category_id',
        'prompt_fa',
        'options',
        'correct_option_key',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(QuizBattleCategory::class, 'category_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(QuizBattleQuestionFeedback::class, 'question_id');
    }
}
