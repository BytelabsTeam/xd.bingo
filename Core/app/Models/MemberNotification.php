<?php

namespace App\Models;

use App\Enums\MemberEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberNotification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'event_type',
        'payload',
        'read_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => MemberEventType::class,
            'payload' => 'array',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
