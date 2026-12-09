<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminProvinceStoreRequest;
use App\Http\Requests\Api\Admin\AdminProvinceUpdateRequest;
use App\Http\Resources\Admin\AdminProvinceResource;
use App\Http\Resources\CountryResource;
use App\Http\Resources\ProvinceResource;
use App\Models\Country;
use App\Models\Province;
use App\Services\Admin\AdminProvinceCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminProvinceController extends Controller
{
    public function __construct(
        private readonly AdminProvinceCatalogService $catalog,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $countryId = $request->filled('country_id') ? (int) $request->query('country_id') : null;
        $search = $request->query('search');
        $aiCreated = null;
        if ($request->has('ai_created') && $request->query('ai_created') !== '' && $request->query('ai_created') !== null) {
            $aiCreated = filter_var($request->query('ai_created'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return $this->catalog->listForAdmin(
            $countryId,
            is_string($search) ? $search : null,
            $aiCreated,
        );
    }

    public function store(AdminProvinceStoreRequest $request): JsonResponse
    {
        $province = $this->catalog->create($request->validated());

        return (new AdminProvinceResource($province))
            ->response()
            ->setStatusCode(201);
    }

    public function update(AdminProvinceUpdateRequest $request, Province $province): AdminProvinceResource
    {
        $province = $this->catalog->update($province, $request->validated());

        return new AdminProvinceResource($province);
    }

    public function destroy(Province $province): JsonResponse
    {
        $this->catalog->delete($province);

        return response()->json(['ok' => true]);
    }

    public function countryOptions(): AnonymousResourceCollection
    {
        $countries = Country::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CountryResource::collection($countries);
    }

    public function provinceOptions(Request $request): AnonymousResourceCollection
    {
        $query = Province::query()
            ->with('country')
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($request->filled('country_id')) {
            $query->where('country_id', (int) $request->query('country_id'));
        }

        return ProvinceResource::collection($query->get());
    }
}
