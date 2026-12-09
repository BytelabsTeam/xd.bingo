<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminQuizBattleCategoryRequest;
use App\Http\Requests\Api\Admin\AdminQuizBattleImportRequest;
use App\Http\Requests\Api\Admin\AdminQuizBattleQuestionRequest;
use App\Models\QuizBattleCategory;
use App\Models\QuizBattleQuestion;
use App\Services\Admin\AdminQuizBattleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminQuizBattleController extends Controller
{
    public function __construct(
        private readonly AdminQuizBattleService $service,
    ) {}

    public function categories()
    {
        return $this->service->listCategories();
    }

    public function storeCategory(AdminQuizBattleCategoryRequest $request)
    {
        return $this->service->createCategory($request->validated());
    }

    public function updateCategory(AdminQuizBattleCategoryRequest $request, QuizBattleCategory $category)
    {
        return $this->service->updateCategory($category, $request->validated());
    }

    public function questions(Request $request)
    {
        $categoryId = $request->query('category_id') ? (int) $request->query('category_id') : null;
        $search = $request->query('search');

        return $this->service->listQuestions($categoryId, is_string($search) ? $search : null);
    }

    public function storeQuestion(AdminQuizBattleQuestionRequest $request)
    {
        return $this->service->createQuestion($request->validated());
    }

    public function updateQuestion(AdminQuizBattleQuestionRequest $request, QuizBattleQuestion $question)
    {
        return $this->service->updateQuestion($question, $request->validated());
    }

    public function destroyQuestion(QuizBattleQuestion $question): JsonResponse
    {
        $this->service->deleteQuestion($question);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function import(AdminQuizBattleImportRequest $request): JsonResponse
    {
        $result = $this->service->importQuestions($request->validated('rows'));

        return response()->json(['data' => $result]);
    }

    public function feedback(Request $request)
    {
        $questionId = $request->query('question_id') ? (int) $request->query('question_id') : null;

        return $this->service->feedbackSummary($questionId);
    }
}
