<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagPairMatchFindResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'match' => $this->resource['match'],
            'reel' => $this->resource['reel'],
            'run_id' => $this->resource['run_id'],
            'quota_limit' => $this->resource['quota_limit'] ?? null,
            'remaining' => $this->resource['remaining'] ?? null,
        ];
    }
}
