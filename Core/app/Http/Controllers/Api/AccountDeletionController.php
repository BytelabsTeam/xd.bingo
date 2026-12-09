<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DeleteAccountRequest;
use App\Http\Resources\AccountDeletionQuestionResource;
use App\Services\Account\AccountDeletionSurveyService;
use App\Support\AccountDeletionConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountDeletionController extends Controller
{
    public function __construct(
        private readonly AccountDeletionSurveyService $survey,
    ) {}

    public function survey(Request $request): JsonResponse
    {
        $questions = $this->survey->activeQuestions();

        return response()->json([
            'confirmation_phrase' => AccountDeletionConfirmation::PHRASE,
            'questions' => AccountDeletionQuestionResource::collection($questions)->resolve(),
        ]);
    }

    public function delete(DeleteAccountRequest $request): JsonResponse
    {
        $user = $this->survey->deleteAccount(
            $request->user(),
            (string) $request->validated('confirmation'),
            $request->validated('answers'),
        );

        return response()->json([
            'account_status' => $user->account_status->value,
            'deleted_at' => $user->deleted_at?->toIso8601String(),
            'deletion_reason' => $user->deletion_reason,
        ]);
    }
}
