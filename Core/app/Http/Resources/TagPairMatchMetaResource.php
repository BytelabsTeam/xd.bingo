<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagPairMatchMetaResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'reel_size' => $this->resource['reel_size'],
            'enabled' => $this->resource['enabled'],
            'quota_limit' => $this->resource['quota_limit'] ?? null,
            'remaining' => $this->resource['remaining'] ?? null,
        ];
    }
}
