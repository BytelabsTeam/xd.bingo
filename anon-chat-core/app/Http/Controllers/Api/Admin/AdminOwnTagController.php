<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\TagType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminOwnTagBulkRequest;
use App\Http\Requests\Api\Admin\AdminOwnTagRequest;
use App\Http\Resources\OwnTagGroupResource;
use App\Http\Resources\OwnTagResource;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Services\OwnTags\OwnTagCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOwnTagController extends Controller
{
    public function __construct(
        private readonly OwnTagCatalogService $catalog,
    ) {}

    public function index(Request $request)
    {
        $category = null;
        if ($request->filled('category')) {
            $category = TagType::tryFrom((string) $request->query('category'));
        }

        $search = $request->query('search');
        $isActive = null;
        if ($request->has('is_active') && $request->query('is_active') !== '' && $request->query('is_active') !== null) {
            $isActive = filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return $this->catalog->listForAdmin(
            $category,
            is_string($search) ? $search : null,
            $isActive,
        );
    }

    public function export(Request $request): JsonResponse
    {
        $category = null;
        if ($request->filled('category')) {
            $category = TagType::tryFrom((string) $request->query('category'));
        }

        return response()->json([
            'data' => OwnTagResource::collection($this->catalog->exportAll($category))->resolve(),
        ]);
    }

    public function groups(Request $request): JsonResponse
    {
        $category = null;
        if ($request->filled('category')) {
            $category = TagType::tryFrom((string) $request->query('category'));
        }

        $query = OwnTagGroup::query()->orderBy('sort_order')->orderBy('name');
        if ($category !== null) {
            $query->where('category', $category);
        }

        return response()->json([
            'data' => OwnTagGroupResource::collection($query->get())->resolve(),
        ]);
    }

    public function store(AdminOwnTagRequest $request): OwnTagResource
    {
        $ownTag = $this->catalog->create($request->validated());

        return new OwnTagResource($ownTag->load(['group']));
    }

    public function bulk(AdminOwnTagBulkRequest $request): JsonResponse
    {
        $result = $this->catalog->bulkUpsert($request->validated('rows'));

        return response()->json(['data' => $result]);
    }

    public function update(AdminOwnTagRequest $request, OwnTag $ownTag): OwnTagResource
    {
        $ownTag = $this->catalog->update($ownTag, $request->validated());

        return new OwnTagResource($ownTag->loadMissing('group'));
    }

    public function destroy(OwnTag $ownTag): JsonResponse
    {
        return response()->json(['data' => $this->catalog->delete($ownTag)]);
    }
}
