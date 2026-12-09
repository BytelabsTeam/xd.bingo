<?php

namespace App\Http\Resources;

use App\Models\UserGeo;
use App\Services\Geo\UserGeoService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserGeo|null */
class UserGeoStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var UserGeo|null $geo */
        $geo = $this->resource;
        $service = app(UserGeoService::class);

        if ($geo === null) {
            return [
                'has_geo' => false,
                'is_active' => false,
                'updated_at' => null,
                'stale' => false,
                'source' => null,
            ];
        }

        return [
            'has_geo' => $geo->hasActiveCoordinates(),
            'is_active' => (bool) $geo->is_active,
            'updated_at' => $geo->updated_at?->toIso8601String(),
            'stale' => $service->isStale($geo),
            'source' => $geo->source,
        ];
    }
}
