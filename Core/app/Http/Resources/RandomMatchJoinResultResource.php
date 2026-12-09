<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RandomMatchJoinResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource['entry'];
        $quote = $this->resource['quote'];

        return [
            'queue' => [
                'id' => $entry->id,
                'status' => $entry->status->value,
                'match_preference' => $entry->match_preference?->value,
                'age_min' => $entry->age_min,
                'age_max' => $entry->age_max,
                'filter_province_id' => $entry->filter_province_id,
                'filter_city_id' => $entry->filter_city_id,
                'joined_at' => $entry->joined_at?->toIso8601String(),
            ],
            'filter_charges' => $quote['lines'],
            'total_charged' => $quote['total'],
        ];
    }
}
