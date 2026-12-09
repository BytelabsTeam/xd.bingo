<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagPairMatchCompatibilityResource;
use App\Models\TagPairMatchRun;
use App\Services\TagPairMatch\TagPairMatchCompatibilityService;
use App\Services\TagPairMatch\TagPairMatchService;
use App\Support\LocaleResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagPairMatchController extends Controller
{
    public function __construct(
        private readonly TagPairMatchService $tagPairMatch,
        private readonly TagPairMatchCompatibilityService $compatibility,
    ) {}

    public function meta(Request $request): JsonResponse
    {
        return response()->json($this->tagPairMatch->getMeta($request->user()));
    }

    public function find(Request $request): JsonResponse
    {
        return response()->json($this->tagPairMatch->find($request->user()));
    }

    public function compatibility(Request $request, TagPairMatchRun $run): JsonResponse
    {
        $text = $this->compatibility->forRun(
            $request->user(),
            $run,
            LocaleResolver::fromRequest($request),
        );

        return response()->json(new TagPairMatchCompatibilityResource([
            'run_id' => $run->id,
            'text' => $text,
        ]));
    }
}
