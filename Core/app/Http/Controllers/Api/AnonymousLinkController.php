<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AnonymousLinkBlockRequest;
use App\Http\Requests\Api\AnonymousLinkResolveRequest;
use App\Http\Requests\Api\AnonymousLinkReplyRequest;
use App\Http\Requests\Api\AnonymousLinkSendRequest;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\AnonymousLink\AnonymousLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnonymousLinkController extends Controller
{
    public function __construct(
        private readonly AnonymousLinkService $anonymousLink,
    ) {}

    public function myLink(Request $request): JsonResponse
    {
        $regenerate = $request->boolean('regenerate');

        return response()->json($this->anonymousLink->getMyLink($request->user(), $regenerate));
    }

    public function resolve(AnonymousLinkResolveRequest $request): JsonResponse
    {
        return response()->json(
            $this->anonymousLink->resolveTarget($request->validated('slug'))
        );
    }

    public function send(AnonymousLinkSendRequest $request): JsonResponse
    {
        $result = $this->anonymousLink->send($request->user(), $request->toDto());

        return response()->json($result, 201);
    }

    public function inbox(Request $request): JsonResponse
    {
        return $this->anonymousLink->listInbox($request->user())->response();
    }

    public function outbox(Request $request): JsonResponse
    {
        return $this->anonymousLink->listOutbox($request->user())->response();
    }

    public function thread(Request $request, ChatSession $thread): JsonResponse
    {
        return response()->json(
            $this->anonymousLink->getThread(
                $request->user(),
                $thread,
                $request->query('guest_sender_token'),
            )
        );
    }

    public function viewMessage(Request $request, ChatMessage $message): JsonResponse
    {
        return response()->json($this->anonymousLink->viewMessage($request->user(), $message));
    }

    public function reply(AnonymousLinkReplyRequest $request, ChatSession $thread): JsonResponse
    {
        return response()->json(
            $this->anonymousLink->reply(
                $request->user(),
                $thread,
                $request->toDto(),
                $request->input('guest_sender_token'),
            ),
            201
        );
    }

    public function like(Request $request, ChatMessage $message): JsonResponse
    {
        return response()->json($this->anonymousLink->like($request->user(), $message));
    }

    public function block(AnonymousLinkBlockRequest $request): JsonResponse
    {
        $this->anonymousLink->blockSender(
            $request->user(),
            $request->validated('blocked_user_id'),
            $request->validated('guest_sender_token'),
        );

        return response()->json(['message' => 'Blocked'], 201);
    }

    public function listBlocked(Request $request): JsonResponse
    {
        return $this->anonymousLink->listBlocked($request->user())->response();
    }

    public function unblock(Request $request, string $senderKey): JsonResponse
    {
        $this->anonymousLink->unblock($request->user(), $senderKey);

        return response()->json(['message' => 'Unblocked']);
    }
}
