<?php

namespace App\Models;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiOnboardingSession extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'kind',
        'messages',
        'missing_requirements',
        'nearby_match_estimate',
        'pending_location',
        'profile_text_synthesis',
        'match_feedback',
        'steps_snapshot',
        'hardcoded_progress',
        'collectable_tag_extraction',
        'photo_skipped_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AiOnboardingSessionStatus::class,
            'kind' => AiOnboardingSessionKind::class,
            'messages' => 'array',
            'missing_requirements' => 'array',
            'pending_location' => 'array',
            'profile_text_synthesis' => 'array',
            'match_feedback' => 'array',
            'steps_snapshot' => 'array',
            'hardcoded_progress' => 'array',
            'collectable_tag_extraction' => 'array',
            'photo_skipped_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
