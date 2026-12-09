<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RealtimeBridgeTokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var array{token: string, expires_at: null, realtime: array<string, mixed>} $payload */
        $payload = $this->resource;

        return [
            'token' => $payload['token'],
            'token_type' => 'Bearer',
            'expires_at' => null,
            'realtime' => $payload['realtime'],
        ];
    }
}
