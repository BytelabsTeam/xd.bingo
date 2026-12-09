<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserActivityEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'activity_hour',
        'source',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'activity_hour' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
