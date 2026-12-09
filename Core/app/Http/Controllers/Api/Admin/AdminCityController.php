<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminCityStoreRequest;
use App\Http\Requests\Api\Admin\AdminCityUpdateRequest;
use App\Http\Resources\Admin\AdminCityResource;
use App\Models\City;
use App\Services\Admin\AdminCityCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminCityController extends Controller
{
    public function __construct(
        private readonly AdminCityCatalogService $catalog,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $provinceId = $request->filled('province_id') ? (int) $request->query('province_id') : null;
        $countryId = $request->filled('country_id') ? (int) $request->query('country_id') : null;
        $search = $request->query('search');
        $aiCreated = null;
        if ($request->has('ai_created') && $request->query('ai_created') !== '' && $request->query('ai_created') !== null) {
            $aiCreated = filter_var($request->query('ai_created'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return $this->catalog->listForAdmin(
            $provinceId,
            $countryId,
            is_string($search) ? $search : null,
            $aiCreated,
        );
    }

    public function store(AdminCityStoreRequest $request): JsonResponse
    {
        $city = $this->catalog->create($request->validated());

        return (new AdminCityResource($city))
            ->response()
            ->setStatusCode(201);
    }

    public function update(AdminCityUpdateRequest $request, City $city): AdminCityResource
    {
        $city = $this->catalog->update($city, $request->validated());

        return new AdminCityResource($city);
    }

    public function destroy(City $city): JsonResponse
    {
        $this->catalog->delete($city);

        return response()->json(['ok' => true]);
    }
}
