<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SendDirectRequestRequest;
use App\Models\ChatSession;
use App\Services\DirectRequest\DirectRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectRequestController extends Controller
{
    public function __construct(
        private readonly DirectRequestService $directRequests,
    ) {}

    public function send(SendDirectRequestRequest $request): JsonResponse
    {
        return response()->json(
            $this->directRequests->send($request->user(), $request->toDto()),
            201
        );
    }

    public function incoming(Request $request): JsonResponse
    {
        $includeAccepted = $request->boolean('include_accepted', false);
        $result = $this->directRequests->listIncoming($request->user(), $includeAccepted);

        if ($result instanceof \Illuminate\Http\Resources\Json\AnonymousResourceCollection) {
            return $result->response();
        }

        return response()->json($result);
    }

    public function outgoing(Request $request): JsonResponse
    {
        return $this->directRequests->listOutgoing($request->user())->response();
    }

    public function pending(Request $request): JsonResponse
    {
        return response()->json($this->directRequests->listPending($request->user()));
    }

    public function show(Request $request, ChatSession $chatRequest): JsonResponse
    {
        return response()->json($this->directRequests->get($request->user(), $chatRequest));
    }

    public function accept(Request $request, ChatSession $chatRequest): JsonResponse
    {
        return response()->json($this->directRequests->accept($request->user(), $chatRequest));
    }

    public function reject(Request $request, ChatSession $chatRequest): JsonResponse
    {
        return response()->json($this->directRequests->reject($request->user(), $chatRequest));
    }

    public function cancel(Request $request, ChatSession $chatRequest): JsonResponse
    {
        return response()->json($this->directRequests->cancel($request->user(), $chatRequest));
    }
}
