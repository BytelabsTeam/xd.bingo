<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiMatchListMetaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'period_id' => $this->resource['period_id'],
            'expires_at' => $this->resource['expires_at'],
            'refresh_in_seconds' => $this->resource['refresh_in_seconds'],
            'list_size' => $this->resource['list_size'],
            'first_period_free' => (bool) ($this->resource['first_period_free'] ?? false),
        ];
    }
}
