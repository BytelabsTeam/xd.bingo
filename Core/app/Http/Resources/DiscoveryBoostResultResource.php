<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscoveryBoostResultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'boost_expires_at' => $this->resource['boost_expires_at'],
            'duration_hours' => (int) $this->resource['duration_hours'],
            'boost_days_spent' => (int) ($this->resource['boost_days_spent'] ?? 0),
            'boost_days_remaining' => $this->resource['boost_days_remaining'],
        ];
    }
}
