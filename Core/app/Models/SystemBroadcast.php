<?php

namespace App\Models;

use App\Enums\BroadcastStatus;
use App\Enums\MediaKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemBroadcast extends Model
{
    protected $fillable = [
        'title',
        'body',
        'media_ref',
        'media_kind',
        'media_mime',
        'segment',
        'status',
        'recipient_count',
        'sent_count',
        'failed_count',
        'created_by',
        'scheduled_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'segment' => 'array',
            'status' => BroadcastStatus::class,
            'media_kind' => MediaKind::class,
            'recipient_count' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
