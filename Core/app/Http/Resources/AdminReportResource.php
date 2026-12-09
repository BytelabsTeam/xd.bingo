<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserReport */
class AdminReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'reason' => $this->reason,
            'status' => $this->status?->value,
            'reporter' => $this->whenLoaded('reporter', fn () => [
                'id' => $this->reporter->id,
                'display_name' => $this->reporter->display_name,
            ]),
            'reported_user' => $this->whenLoaded('reportedUser', fn () => [
                'id' => $this->reportedUser->id,
                'display_name' => $this->reportedUser->display_name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
