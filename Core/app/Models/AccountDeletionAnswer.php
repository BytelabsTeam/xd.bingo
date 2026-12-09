<?php

namespace App\Models;

use App\Enums\AccountDeletionQuestionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountDeletionAnswer extends Model
{
    protected $fillable = [
        'event_id',
        'question_id',
        'question_type',
        'prompt_fa_snapshot',
        'selected_option_ids',
        'selected_option_labels_snapshot',
        'free_text',
        'scale_value',
    ];

    protected function casts(): array
    {
        return [
            'question_type' => AccountDeletionQuestionType::class,
            'selected_option_ids' => 'array',
            'selected_option_labels_snapshot' => 'array',
            'scale_value' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(AccountDeletionEvent::class, 'event_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(AccountDeletionQuestion::class, 'question_id');
    }
}
