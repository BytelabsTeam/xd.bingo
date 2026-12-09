<?php

namespace App\Models;

use App\Enums\PlanDiscountType;
use App\Enums\PlanDuration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanPrice extends Model
{
    protected $fillable = [
        'plan_id',
        'duration',
        'price_irr',
        'discount_type',
        'discount_value',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'duration' => PlanDuration::class,
            'price_irr' => 'integer',
            'discount_type' => PlanDiscountType::class,
            'discount_value' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
