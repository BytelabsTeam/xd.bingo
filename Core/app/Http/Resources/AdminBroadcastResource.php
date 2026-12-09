<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SystemBroadcast */
class AdminBroadcastResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'media_ref' => $this->media_ref,
            'media_kind' => $this->media_kind?->value,
            'media_mime' => $this->media_mime,
            'segment' => $this->segment,
            'status' => $this->status?->value,
            'recipient_count' => (int) $this->recipient_count,
            'sent_count' => (int) $this->sent_count,
            'failed_count' => (int) $this->failed_count,
            'created_by' => $this->created_by,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
