<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gateway' => $this->gateway?->value,
            'status' => $this->status?->value,
            'plan_price_id' => $this->plan_price_id,
            'base_amount_irr' => $this->base_amount_irr,
            'discount_type' => $this->discount_type?->value,
            'discount_value' => $this->discount_value,
            'discount_amount_irr' => $this->discount_amount_irr,
            'amount_irr' => $this->amount_irr,
            'payment_link' => $this->gateway_payment_link,
            'return_url' => $this->return_url,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'meta' => $this->meta,
        ];
    }
}
