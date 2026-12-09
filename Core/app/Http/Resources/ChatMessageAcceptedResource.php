<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatMessageAcceptedResource extends JsonResource
{
    /**
     * @param  array{client_message_id: string, session_id: int, status: string}  $resource
     */
    public function __construct(array $resource)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'client_message_id' => $this->resource['client_message_id'],
            'session_id' => $this->resource['session_id'],
            'status' => $this->resource['status'],
        ];
    }
}
