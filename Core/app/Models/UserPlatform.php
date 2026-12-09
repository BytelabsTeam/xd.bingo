<?php

namespace App\Models;

use App\Enums\Platform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPlatform extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'external_user_id',
        'platform_display_name',
        'platform_avatar_ref',
        'profile_snapshot',
        'platform_metadata',
        'linked_at',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'platform' => Platform::class,
            'profile_snapshot' => 'array',
            'platform_metadata' => 'array',
            'linked_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
