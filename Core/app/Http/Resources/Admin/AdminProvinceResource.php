<?php

namespace App\Http\Resources\Admin;

use App\Models\Province;
use App\Services\Admin\AdminProvinceCatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Province */
class AdminProvinceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $country = $this->relationLoaded('country') ? $this->country : null;

        return [
            'id' => $this->id,
            'country_id' => $this->country_id,
            'country' => $country !== null ? [
                'id' => $country->id,
                'name' => $country->name,
            ] : null,
            'name' => $this->name,
            'slug' => $this->slug,
            'sort_order' => (int) $this->sort_order,
            'city_count' => (int) ($this->city_count ?? 0),
            'user_count' => (int) ($this->user_count ?? 0),
            'is_ai_created' => (int) $this->sort_order === AdminProvinceCatalogService::AI_CREATED_SORT_ORDER,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
