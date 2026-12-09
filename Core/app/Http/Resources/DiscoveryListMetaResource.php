<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiscoveryListMetaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'period_id' => $this->resource['period_id'],
            'expires_at' => $this->resource['expires_at'],
            'refresh_in_seconds' => $this->resource['refresh_in_seconds'],
            'page_size' => $this->resource['page_size'],
            'next_page_coins' => $this->resource['next_page_coins'] ?? 0,
            'max_unlocked_page' => $this->resource['max_unlocked_page'],
            'ranking_profile_name' => $this->resource['ranking_profile_name'] ?? null,
            'exhausted' => (bool) ($this->resource['exhausted'] ?? false),
            'filters' => $this->resource['filters'] ?? null,
        ];
    }
}
