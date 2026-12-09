<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminPreviewAiOnboardingStepRequest;
use App\Http\Requests\Api\Admin\AdminUpdateAiOnboardingStepRequest;
use App\Http\Requests\Api\Admin\AdminUpdateAiOnboardingSystemPromptsRequest;
use App\Http\Resources\AiOnboardingStepResource;
use App\Models\AiOnboardingStep;
use App\Services\Admin\AdminAiOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminAiOnboardingController extends Controller
{
    public function __construct(
        private readonly AdminAiOnboardingService $service,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return AiOnboardingStepResource::collection($this->service->listSteps());
    }

    public function show(AiOnboardingStep $step): AiOnboardingStepResource
    {
        return new AiOnboardingStepResource($step);
    }

    public function update(AdminUpdateAiOnboardingStepRequest $request, AiOnboardingStep $step): AiOnboardingStepResource
    {
        return new AiOnboardingStepResource($this->service->updateStep($step, $request->validated()));
    }

    public function systemPrompts(): JsonResponse
    {
        return response()->json($this->service->getSystemPrompts());
    }

    public function updateSystemPrompts(AdminUpdateAiOnboardingSystemPromptsRequest $request): JsonResponse
    {
        return response()->json($this->service->updateSystemPrompts($request->validated()));
    }

    public function defaults(): JsonResponse
    {
        return response()->json($this->service->defaults());
    }

    public function preview(AdminPreviewAiOnboardingStepRequest $request): JsonResponse
    {
        $payload = $this->service->preview(
            stepKey: (string) $request->validated('step_key'),
            locale: (string) $request->validated('locale', 'fa'),
            field: $request->validated('field'),
            sampleName: $request->validated('sample_display_name'),
            sampleEstimate: $request->validated('sample_estimate') !== null
                ? (int) $request->validated('sample_estimate')
                : null,
        );

        return response()->json($payload);
    }
}
