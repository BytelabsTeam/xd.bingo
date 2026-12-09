<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReferralRewardsSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = is_array($this->resource) ? $this->resource : [];

        return [
            'qualified_count' => (int) ($data['qualified_count'] ?? 0),
            'program_started_at' => $data['program_started_at'] ?? null,
            'milestones' => $data['milestones'] ?? [],
            'next_milestone' => $data['next_milestone'] ?? null,
        ];
    }
}
