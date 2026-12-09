<?php

namespace App\Http\Controllers\Api;

use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Http\Controllers\Controller;
use App\Services\OwnTags\OwnTagAssignmentService;
use App\Services\OwnTags\OwnTagCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnTagController extends Controller
{
    public function __construct(
        private readonly OwnTagCatalogService $catalog,
        private readonly OwnTagAssignmentService $assignments,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $category = null;
        if ($request->filled('category')) {
            $category = TagType::tryFrom((string) $request->query('category'));
            if ($category === null || $category === TagType::Behavior) {
                return response()->json([
                    'message' => 'Invalid category.',
                    'errors' => ['category' => ['Invalid own-tag category.']],
                ], 422);
            }
        }

        $assignmentRaw = $request->query('assignment');
        $assignment = TagAssignmentType::Self;
        if ($assignmentRaw !== null && $assignmentRaw !== '') {
            $assignment = match (strtolower((string) $assignmentRaw)) {
                'self' => TagAssignmentType::Self,
                'desired' => TagAssignmentType::Desired,
                default => null,
            };
            if ($assignment === null) {
                return response()->json([
                    'message' => 'Invalid assignment.',
                    'errors' => ['assignment' => ['assignment must be Self or Desired.']],
                ], 422);
            }
        }

        $groups = $this->catalog->listActiveGroupsResource($category)->resolve();
        $payload = [
            'data' => $this->catalog->listActiveResource($category)->resolve(),
            'groups' => $groups,
            'max_per_user' => $this->catalog->maxPerUser(),
            'categories' => array_map(
                static fn (TagType $type): string => $type->value,
                TagType::collectableCases(),
            ),
        ];

        if ($assignment === TagAssignmentType::Desired) {
            $partnerGender = $this->assignments->partnerGenderFor($request->user());
            $payload['groups'] = $this->catalog->applyDesiredAppearanceGroupRules($groups);
            $payload['assignment'] = TagAssignmentType::Desired->value;
            $payload['partner_gender'] = $partnerGender?->value;
        }

        return response()->json($payload);
    }
}
