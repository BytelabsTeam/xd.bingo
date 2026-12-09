<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PlanDiscountType;
use App\Enums\Platform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'user_id',
        'plan_price_id',
        'gateway',
        'status',
        'base_amount_irr',
        'discount_type',
        'discount_value',
        'discount_amount_irr',
        'amount_irr',
        'gateway_invoice_id',
        'gateway_payment_link',
        'platform',
        'return_url',
        'paid_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => PaymentStatus::class,
            'platform' => Platform::class,
            'discount_type' => PlanDiscountType::class,
            'base_amount_irr' => 'integer',
            'discount_value' => 'integer',
            'discount_amount_irr' => 'integer',
            'amount_irr' => 'integer',
            'paid_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function planPrice(): BelongsTo
    {
        return $this->belongsTo(PlanPrice::class);
    }
}
