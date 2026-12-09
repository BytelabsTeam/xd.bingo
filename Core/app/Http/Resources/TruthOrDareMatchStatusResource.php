<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TruthOrDareMatchStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'state' => $this->resource['state'] ?? 'none',
            'mode' => $this->resource['mode'] ?? null,
            'session_id' => $this->resource['session_id'] ?? null,
            'partner_user_id' => $this->resource['partner_user_id'] ?? null,
            'joined_at' => $this->resource['joined_at'] ?? null,
        ];
    }
}
