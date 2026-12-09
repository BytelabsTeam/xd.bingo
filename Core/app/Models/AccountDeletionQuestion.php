<?php

namespace App\Models;

use App\Enums\AccountDeletionQuestionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountDeletionQuestion extends Model
{
    protected $fillable = [
        'prompt_fa',
        'type',
        'sort_order',
        'is_active',
        'scale_min',
        'scale_max',
    ];

    protected function casts(): array
    {
        return [
            'type' => AccountDeletionQuestionType::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'scale_min' => 'integer',
            'scale_max' => 'integer',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(AccountDeletionQuestionOption::class, 'question_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function activeOptions(): HasMany
    {
        return $this->options()->where('is_active', true);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AccountDeletionAnswer::class, 'question_id');
    }
}
