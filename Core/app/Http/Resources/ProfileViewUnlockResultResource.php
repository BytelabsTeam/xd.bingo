<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileViewUnlockResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'item' => $this->resource['item'],
            'unlock_remaining' => $this->resource['unlock_remaining'] ?? null,
        ];
    }
}
