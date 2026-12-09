<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminMemberInsightsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'engagement' => $this->resource['engagement'],
            'funnel' => $this->resource['funnel'],
            'funnel_states' => $this->resource['funnel_states'],
            'economy' => $this->resource['economy'],
            'matching' => $this->resource['matching'],
            'discovery' => $this->resource['discovery'],
            'referrals' => $this->resource['referrals'],
            'trust' => $this->resource['trust'],
        ];
    }
}
