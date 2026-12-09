<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminAccountDeletionAnalyticsRequest;
use App\Http\Requests\Api\Admin\AdminAccountDeletionQuestionReorderRequest;
use App\Http\Requests\Api\Admin\AdminAccountDeletionQuestionRequest;
use App\Http\Resources\Admin\AdminAccountDeletionQuestionResource;
use App\Models\AccountDeletionQuestion;
use App\Services\Admin\AdminAccountDeletionAnalyticsService;
use App\Services\Admin\AdminAccountDeletionQuestionService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class AdminAccountDeletionController extends Controller
{
    public function __construct(
        private readonly AdminAccountDeletionQuestionService $questions,
        private readonly AdminAccountDeletionAnalyticsService $analytics,
    ) {}

    public function indexQuestions(): JsonResponse
    {
        return response()->json([
            'data' => AdminAccountDeletionQuestionResource::collection($this->questions->list())->resolve(),
        ]);
    }

    public function storeQuestion(AdminAccountDeletionQuestionRequest $request): JsonResponse
    {
        $question = $this->questions->create($request->validated());

        return response()->json(new AdminAccountDeletionQuestionResource($question), 201);
    }

    public function updateQuestion(
        AccountDeletionQuestion $question,
        AdminAccountDeletionQuestionRequest $request,
    ): JsonResponse {
        $updated = $this->questions->update($question, $request->validated());

        return response()->json(new AdminAccountDeletionQuestionResource($updated));
    }

    public function destroyQuestion(AccountDeletionQuestion $question): JsonResponse
    {
        $this->questions->delete($question);

        return response()->json(['deleted' => true]);
    }

    public function reorderQuestions(AdminAccountDeletionQuestionReorderRequest $request): JsonResponse
    {
        $this->questions->reorder($request->validated('items'));

        return response()->json([
            'data' => AdminAccountDeletionQuestionResource::collection($this->questions->list())->resolve(),
        ]);
    }

    public function analytics(AdminAccountDeletionAnalyticsRequest $request): JsonResponse
    {
        $from = $request->validated('from')
            ? Carbon::parse($request->validated('from'))
            : null;
        $to = $request->validated('to')
            ? Carbon::parse($request->validated('to'))
            : null;

        return response()->json($this->analytics->analytics($from, $to));
    }
}
