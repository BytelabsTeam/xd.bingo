<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanEntitlement extends Model
{
    protected $fillable = [
        'plan_id',
        'feature_key',
        'access',
        'quota_limit',
        'quota_period',
        'limits_by_gender',
    ];

    protected function casts(): array
    {
        return [
            'feature_key' => PlanFeatureKey::class,
            'access' => PlanAccess::class,
            'quota_limit' => 'integer',
            'quota_period' => PlanQuotaPeriod::class,
            'limits_by_gender' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function limitFor(?Gender $gender): ?int
    {
        if ($this->access === PlanAccess::Unlimited || $this->access === PlanAccess::Binary) {
            return null;
        }

        if ($this->access === PlanAccess::Denied) {
            return 0;
        }

        $map = $this->limits_by_gender ?? [];
        if ($gender !== null && array_key_exists($gender->value, $map) && $map[$gender->value] !== null) {
            return (int) $map[$gender->value];
        }

        return $this->quota_limit !== null ? (int) $this->quota_limit : 0;
    }
}
