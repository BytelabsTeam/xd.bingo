<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileViewRecordResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'profile_view_id' => $this->resource['profile_view_id'],
            'viewed_user_id' => $this->resource['viewed_user_id'],
            'created' => (bool) ($this->resource['created'] ?? false),
            'last_viewed_at' => $this->resource['last_viewed_at'],
        ];
    }
}
