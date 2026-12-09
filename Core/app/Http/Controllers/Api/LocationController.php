<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Rules\KnownCountryId;
use App\Rules\KnownProvinceId;
use App\Services\Location\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LocationController extends Controller
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {}

    public function provinces(Request $request): JsonResponse|Response
    {
        $request->validate([
            'country_id' => ['sometimes', 'integer', new KnownCountryId],
        ]);

        $countryId = $request->has('country_id') ? (int) $request->query('country_id') : null;

        return $this->cachedJson($request, $this->locationService->listProvinces($countryId));
    }

    public function cities(Request $request): JsonResponse|Response
    {
        $request->validate([
            'province_id' => ['required', 'integer', new KnownProvinceId],
        ]);

        return $this->cachedJson(
            $request,
            $this->locationService->listCities((int) $request->query('province_id')),
        );
    }

    /**
     * @param  array{payload: list<array<string, mixed>>, etag: string, ttl: int}  $result
     */
    private function cachedJson(Request $request, array $result): JsonResponse|Response
    {
        $etag = $result['etag'];
        $ttl = max(60, (int) $result['ttl']);

        if ($this->etagMatches($request->headers->get('If-None-Match'), $etag)) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', "public, max-age={$ttl}, s-maxage={$ttl}")
                ->header('Vary', 'Accept-Language');
        }

        return response()
            ->json($result['payload'])
            ->header('ETag', $etag)
            ->header('Cache-Control', "public, max-age={$ttl}, s-maxage={$ttl}")
            ->header('Vary', 'Accept-Language');
    }

    private function etagMatches(?string $ifNoneMatch, string $etag): bool
    {
        if ($ifNoneMatch === null || $ifNoneMatch === '') {
            return false;
        }

        foreach (array_map('trim', explode(',', $ifNoneMatch)) as $candidate) {
            if ($candidate === '*' || $candidate === $etag || $candidate === 'W/'.$etag) {
                return true;
            }
        }

        return false;
    }
}
