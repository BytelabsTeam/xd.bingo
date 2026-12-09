<?php

namespace App\Models;

use App\Enums\Platform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountDeletionEvent extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
    ];

    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(AccountDeletionAnswer::class, 'event_id');
    }
}
