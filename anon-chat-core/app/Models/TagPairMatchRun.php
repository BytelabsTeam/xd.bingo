<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TagPairMatchRun extends Model
{
    protected $fillable = [
        'seeker_id',
        'matched_user_id',
        'score',
        'charged_coins',
        'compatibility_text',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'charged_coins' => 'integer',
        ];
    }

    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_id');
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }
}
