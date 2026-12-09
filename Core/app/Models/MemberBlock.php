<?php

namespace App\Models;

use App\Enums\BlockScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberBlock extends Model
{
    protected $fillable = [
        'blocker_id',
        'blocked_user_id',
        'blocked_guest_token',
        'scope',
    ];

    protected function casts(): array
    {
        return [
            'scope' => BlockScope::class,
        ];
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blockedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id');
    }
}
