<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminTruthOrDareImportRequest;
use App\Http\Requests\Api\Admin\AdminTruthOrDareQuestionRequest;
use App\Http\Requests\Api\Admin\AdminTruthOrDareCategoryRequest;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use App\Services\Admin\AdminTruthOrDareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminTruthOrDareController extends Controller
{
    public function __construct(
        private readonly AdminTruthOrDareService $service,
    ) {}

    public function categories()
    {
        return $this->service->listCategories();
    }

    public function updateCategory(AdminTruthOrDareCategoryRequest $request, TruthOrDareQuestionCategory $category)
    {
        return $this->service->updateCategory($category, $request->validated());
    }

    public function questions(Request $request)
    {
        $categoryId = $request->query('category_id') ? (int) $request->query('category_id') : null;
        $search = $request->query('search');

        return $this->service->listQuestions($categoryId, is_string($search) ? $search : null);
    }

    public function storeQuestion(AdminTruthOrDareQuestionRequest $request)
    {
        return $this->service->createQuestion($request->validated());
    }

    public function updateQuestion(AdminTruthOrDareQuestionRequest $request, TruthOrDareQuestion $question)
    {
        return $this->service->updateQuestion($question, $request->validated());
    }

    public function destroyQuestion(TruthOrDareQuestion $question): JsonResponse
    {
        $this->service->deleteQuestion($question);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function import(AdminTruthOrDareImportRequest $request): JsonResponse
    {
        $result = $this->service->importQuestions($request->validated('rows'));

        return response()->json(['data' => $result]);
    }
}
