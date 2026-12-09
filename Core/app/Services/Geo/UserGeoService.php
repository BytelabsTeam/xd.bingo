<?php

namespace App\Services\Geo;

use App\DTO\Geo\UpsertUserGeoData;
use App\Http\Resources\UserGeoStatusResource;
use App\Models\User;
use App\Models\UserGeo;
use App\Support\Geo\GeoHash;
use App\Support\Geo\GeoMath;
use Illuminate\Support\Carbon;

class UserGeoService
{
    public function status(User $user): UserGeoStatusResource
    {
        return new UserGeoStatusResource($user->geo);
    }

    public function upsert(User $user, UpsertUserGeoData $data, string $source): array
    {
        $decimals = (int) config('nahsenas.user_geo.quantize_decimals', 3);
        $precision = (int) config('nahsenas.user_geo.geohash_precision', 6);
        $rateLimitSeconds = (int) config('nahsenas.user_geo.rate_limit_seconds', 60);
        $meaningfulMoveKm = (float) config('nahsenas.user_geo.meaningful_move_km', 1.5);

        $lat = GeoMath::quantize($data->lat, $decimals);
        $lng = GeoMath::quantize($data->lng, $decimals);
        $geohash = GeoHash::encode($lat, $lng, $precision);
        $accuracyM = $data->accuracy !== null ? (int) round($data->accuracy) : null;
        $recordedAt = $data->recordedAt !== null
            ? Carbon::parse($data->recordedAt)
            : now();

        /** @var UserGeo|null $existing */
        $existing = $user->geo;

        if ($existing !== null
            && $existing->hasActiveCoordinates()
            && $existing->updated_at !== null
            && $existing->updated_at->gt(now()->subSeconds($rateLimitSeconds))
        ) {
            $movedKm = GeoMath::distanceKm(
                (float) $existing->lat,
                (float) $existing->lng,
                $lat,
                $lng,
            );

            if ($movedKm < $meaningfulMoveKm) {
                return [
                    'ok' => true,
                    'geo' => (new UserGeoStatusResource($existing))->resolve(),
                    'skipped' => true,
                ];
            }
        }

        $geo = UserGeo::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'lat' => $lat,
                'lng' => $lng,
                'accuracy_m' => $accuracyM,
                'geohash' => $geohash,
                'recorded_at' => $recordedAt,
                'is_active' => true,
                'source' => $source,
            ],
        );

        $user->setRelation('geo', $geo);

        return [
            'ok' => true,
            'geo' => (new UserGeoStatusResource($geo))->resolve(),
        ];
    }

    public function clear(User $user): array
    {
        /** @var UserGeo|null $geo */
        $geo = $user->geo;

        if ($geo === null) {
            $geo = UserGeo::query()->create([
                'user_id' => $user->id,
                'lat' => null,
                'lng' => null,
                'accuracy_m' => null,
                'geohash' => null,
                'recorded_at' => null,
                'is_active' => false,
                'source' => null,
            ]);
        } else {
            $geo->fill([
                'lat' => null,
                'lng' => null,
                'accuracy_m' => null,
                'geohash' => null,
                'recorded_at' => null,
                'is_active' => false,
            ]);
            $geo->save();
        }

        $user->setRelation('geo', $geo);

        return [
            'ok' => true,
            'geo' => (new UserGeoStatusResource($geo))->resolve(),
        ];
    }

    public function isStale(?UserGeo $geo): bool
    {
        if ($geo === null || ! $geo->hasActiveCoordinates() || $geo->updated_at === null) {
            return false;
        }

        $staleDays = (int) config('nahsenas.user_geo.stale_days', 7);

        return $geo->updated_at->lt(now()->subDays($staleDays));
    }
}
