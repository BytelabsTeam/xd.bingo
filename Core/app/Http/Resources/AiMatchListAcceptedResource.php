<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiMatchListAcceptedResource extends JsonResource
{
    /**
     * @param  array{period_id: string, expires_at: string, status: string, poll_after_ms: int}  $resource
     */
    public function __construct(array $resource)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'period_id' => $this->resource['period_id'],
            'expires_at' => $this->resource['expires_at'],
            'status' => $this->resource['status'],
            'poll_after_ms' => $this->resource['poll_after_ms'],
        ];
    }
}
