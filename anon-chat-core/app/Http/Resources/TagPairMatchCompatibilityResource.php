<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagPairMatchCompatibilityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'run_id' => $this->resource['run_id'],
            'text' => $this->resource['text'],
        ];
    }
}
