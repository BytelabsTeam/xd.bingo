<?php

namespace App\Http\Resources\Admin;

use App\Models\City;
use App\Services\Admin\AdminCityCatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin City */
class AdminCityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $province = $this->relationLoaded('province') ? $this->province : null;
        $country = $province !== null && $province->relationLoaded('country')
            ? $province->country
            : null;

        return [
            'id' => $this->id,
            'province_id' => $this->province_id,
            'province' => $province !== null ? [
                'id' => $province->id,
                'name' => $province->name,
            ] : null,
            'country' => $country !== null ? [
                'id' => $country->id,
                'name' => $country->name,
            ] : null,
            'name' => $this->name,
            'slug' => $this->slug,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'sort_order' => (int) $this->sort_order,
            'user_count' => (int) ($this->user_count ?? 0),
            'is_ai_created' => (int) $this->sort_order === AdminCityCatalogService::AI_CREATED_SORT_ORDER,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
