<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\TagType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminTagMergeRequest;
use App\Http\Requests\Api\Admin\AdminTagStoreRequest;
use App\Http\Requests\Api\Admin\AdminTagUpdateRequest;
use App\Http\Resources\Admin\AdminTagResource;
use App\Models\Tag;
use App\Services\Admin\AdminTagCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminTagController extends Controller
{
    public function __construct(
        private readonly AdminTagCatalogService $catalog,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $type = null;
        if ($request->filled('type')) {
            $type = TagType::tryFrom((string) $request->query('type'));
        }

        $search = $request->query('search');
        $isActive = null;
        if ($request->has('is_active') && $request->query('is_active') !== '' && $request->query('is_active') !== null) {
            $isActive = filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return $this->catalog->listForAdmin(
            $type,
            is_string($search) ? $search : null,
            $isActive,
        );
    }

    public function store(AdminTagStoreRequest $request): JsonResponse
    {
        $tag = $this->catalog->create($request->validated());

        return (new AdminTagResource($this->hydrateCounts($tag)))
            ->response()
            ->setStatusCode(201);
    }

    public function update(AdminTagUpdateRequest $request, Tag $tag): AdminTagResource
    {
        $tag = $this->catalog->update($tag, $request->validated());

        return new AdminTagResource($this->hydrateCounts($tag));
    }

    public function destroy(Tag $tag): JsonResponse
    {
        $this->catalog->delete($tag);

        return response()->json(['ok' => true]);
    }

    public function merge(AdminTagMergeRequest $request, Tag $tag): AdminTagResource
    {
        $target = Tag::query()->findOrFail((int) $request->validated('target_tag_id'));
        $merged = $this->catalog->merge($tag, $target);

        return new AdminTagResource($this->hydrateCounts($merged));
    }

    private function hydrateCounts(Tag $tag): Tag
    {
        $self = \App\Enums\TagAssignmentType::Self->value;
        $desired = \App\Enums\TagAssignmentType::Desired->value;

        $row = Tag::query()
            ->select('tags.*')
            ->selectRaw(
                '(select count(*) from tag_user where tag_user.tag_id = tags.id and tag_user.assignment_type = ?) as self_count',
                [$self],
            )
            ->selectRaw(
                '(select count(*) from tag_user where tag_user.tag_id = tags.id and tag_user.assignment_type = ?) as desired_count',
                [$desired],
            )
            ->where('tags.id', $tag->id)
            ->firstOrFail();

        return $row;
    }
}
