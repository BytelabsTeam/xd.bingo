<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatSession */
class DirectRequestResource extends JsonResource
{
    public function __construct($resource, public ?int $chatSessionId = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'status' => $this->request_status?->value,
            'session_status' => $this->status->value,
            'chat_session_id' => $this->chatSessionId,
            'initiator_id' => $this->initiator_id,
            'recipient_id' => $this->recipient_id,
            'expires_at' => $this->request_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'role' => $viewer && $this->initiator_id === $viewer->id ? 'sender' : 'recipient',
        ];
    }
}
