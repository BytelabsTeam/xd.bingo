<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerificationSubmitRequest;
use App\Services\Verification\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function __construct(
        private readonly VerificationService $verification,
    ) {}

    public function start(Request $request): JsonResponse
    {
        return response()->json($this->verification->start($request->user()));
    }

    public function submit(VerificationSubmitRequest $request): JsonResponse
    {
        return response()->json($this->verification->submit($request->user(), $request->toDto()));
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->verification->status($request->user()));
    }
}
