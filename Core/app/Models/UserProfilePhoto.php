<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserProfilePhoto extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'storage_path',
        'sort_order',
        'is_primary',
        'face_detected',
        'ai_analysis',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'face_detected' => 'boolean',
            'ai_analysis' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
