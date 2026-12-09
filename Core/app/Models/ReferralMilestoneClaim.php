<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReferralMilestoneClaim extends Model
{
    protected $fillable = [
        'user_id',
        'milestone_key',
        'plan_code',
        'threshold',
        'qualified_count_at_claim',
        'member_subscription_id',
        'granted',
        'claimed_at',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'qualified_count_at_claim' => 'integer',
            'granted' => 'boolean',
            'claimed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function memberSubscription(): BelongsTo
    {
        return $this->belongsTo(MemberSubscription::class);
    }
}
