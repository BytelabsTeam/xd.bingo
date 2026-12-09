<?php

namespace App\Models;

use App\Enums\PlanFeatureKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanQuotaUsage extends Model
{
    protected $fillable = [
        'user_id',
        'feature_key',
        'period_key',
        'used',
    ];

    protected function casts(): array
    {
        return [
            'feature_key' => PlanFeatureKey::class,
            'used' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
