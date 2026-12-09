<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminMemberOverviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'member' => (new AdminMemberProfileResource($this->resource['member']))->resolve(),
            'onboarding' => (new AdminMemberOnboardingResource($this->resource['member']))->resolve(),
            'funnel' => $this->resource['funnel'],
            'funnel_states' => $this->resource['funnel_states'],
            'engagement' => $this->resource['engagement'],
            'subscription' => $this->resource['subscription'] ?? null,
        ];
    }
}
