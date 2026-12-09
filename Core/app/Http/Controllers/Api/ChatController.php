<?php

namespace App\Http\Controllers\Api;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatReactionEmoji;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChatCloseMediaViewRequest;
use App\Http\Requests\Api\ChatDeleteMessageByClientIdRequest;
use App\Http\Requests\Api\ChatEditMessageByClientIdRequest;
use App\Http\Requests\Api\ChatEditMessageRequest;
use App\Http\Requests\Api\ChatListMessagesRequest;
use App\Http\Requests\Api\ChatListSessionsRequest;
use App\Http\Requests\Api\ChatMarkSessionReadRequest;
use App\Http\Requests\Api\ChatSendMessageRequest;
use App\Http\Requests\Api\ChatSetMessageReactionRequest;
use App\Http\Requests\Api\ChatShareProfileRequest;
use App\Http\Resources\ChatInboxItemResource;
use App\Http\Resources\ChatMessageListResource;
use App\Http\Resources\ChatMessageResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMediaViewService;
use App\Services\Chat\ChatMessageDeleteService;
use App\Services\Chat\ChatMessageEditService;
use App\Services\Chat\ChatMessageReactionService;
use App\Services\Chat\ChatMessageReadService;
use App\Services\Chat\ChatAiSuggestionService;
use App\Services\Chat\ChatService;
use App\Services\Chat\UnmatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChatController extends Controller
{
    public function __construct(
        private readonly ChatService $chatService,
        private readonly ChatMessageReadService $messageReads,
        private readonly ChatMessageReactionService $messageReactions,
        private readonly ChatMessageDeleteService $messageDeletes,
        private readonly ChatMessageEditService $messageEdits,
        private readonly ChatMediaViewService $mediaViews,
        private readonly ChatAiSuggestionService $aiSuggestion,
        private readonly UnmatchService $unmatch,
    ) {}

    public function getActive(Request $request): JsonResponse
    {
        $resource = $this->chatService->getActive($request->user());

        return response()->json($resource ?? ['session' => null]);
    }

    public function listSessions(ChatListSessionsRequest $request): JsonResponse
    {
        $result = $this->chatService->listSessions($request->user(), $request->perPage());

        if (is_array($result)) {
            return response()->json($result);
        }

        return $result->response();
    }

    public function showSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->chatService->getSession($request->user(), $session));
    }

    public function pinSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->chatService->pinSession($request->user(), $session));
    }

    public function unpinSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->chatService->unpinSession($request->user(), $session));
    }

    public function muteSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->chatService->muteSession($request->user(), $session));
    }

    public function unmuteSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->chatService->unmuteSession($request->user(), $session));
    }

    public function unmatchSession(Request $request, ChatSession $session): JsonResponse
    {
        return response()->json($this->unmatch->unmatch($request->user(), $session));
    }

    public function listMessages(ChatListMessagesRequest $request): JsonResponse
    {
        $session = $this->chatService->requireSession((int) $request->validated('session_id'));
        $result = $this->chatService->listMessages(
            $session,
            $request->user(),
            $request->perPage(),
            $request->afterId(),
            $request->beforeId(),
            $request->page(),
        );

        if (is_array($result)) {
            return response()->json($result);
        }

        if ($result instanceof AnonymousResourceCollection) {
            return $result->response();
        }

        return response()->json([
            'data' => $result
                ->map(fn (ChatMessageListResource $resource) => $resource->resolve($request))
                ->values()
                ->all(),
        ]);
    }

    public function shareProfile(ChatShareProfileRequest $request): JsonResponse
    {
        return response()->json(
            $this->chatService->shareProfile($request->user(), $request->toDto()),
            201
        );
    }

    public function sendMessage(ChatSendMessageRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $session = $this->chatService->requireSession((int) $validated['session_id']);

        $payload = new MessagePayload(
            contentType: MessageContentType::from($validated['content_type']),
            body: $validated['body'] ?? null,
            mediaRef: $validated['media_ref'] ?? null,
            mediaKind: isset($validated['media_kind'])
                ? MediaKind::from($validated['media_kind'])
                : null,
            replyToMessageId: $validated['reply_to_message_id'] ?? null,
            mediaViewMode: isset($validated['media_view_mode'])
                ? MediaViewMode::from($validated['media_view_mode'])
                : MediaViewMode::Normal,
            mediaViewDurationSeconds: isset($validated['media_view_duration_seconds'])
                ? (int) $validated['media_view_duration_seconds']
                : null,
            clientMessageId: $validated['client_message_id'] ?? null,
            replyToClientMessageId: $validated['reply_to_client_message_id'] ?? null,
        );

        return response()->json(
            $this->chatService->sendMessage($request->user(), $session, $payload),
            202
        );
    }

    public function markSessionRead(ChatMarkSessionReadRequest $request, ChatSession $session): JsonResponse
    {
        $row = $this->messageReads->markRead(
            $request->user(),
            $session,
            (int) $request->validated('last_read_message_id'),
        );

        return response()->json(new ChatInboxItemResource($row));
    }

    public function setMessageReaction(ChatSetMessageReactionRequest $request, ChatMessage $message): JsonResponse
    {
        return response()->json(
            $this->messageReactions->setReaction(
                $request->user(),
                $message,
                ChatReactionEmoji::from($request->validated('emoji')),
            ),
        );
    }

    public function removeMessageReaction(Request $request, ChatMessage $message): JsonResponse
    {
        return response()->json(
            $this->messageReactions->removeReaction($request->user(), $message),
        );
    }

    public function deleteMessage(Request $request, ChatMessage $message): JsonResponse
    {
        $clientMessageId = $request->input('client_message_id');
        $clientMessageId = is_string($clientMessageId) && $clientMessageId !== '' ? $clientMessageId : null;

        return response()->json(
            $this->messageDeletes->deleteByMessageId($request->user(), $message, $clientMessageId),
        );
    }

    public function deleteMessageByClientId(ChatDeleteMessageByClientIdRequest $request): JsonResponse
    {
        $session = $this->chatService->requireSession((int) $request->validated('session_id'));

        return response()->json(
            $this->messageDeletes->deleteByClientMessageId(
                $request->user(),
                $session,
                (string) $request->validated('client_message_id'),
            ),
        );
    }

    public function editMessage(ChatEditMessageRequest $request, ChatMessage $message): JsonResponse
    {
        $clientMessageId = $request->validated('client_message_id') ?? null;
        $clientMessageId = is_string($clientMessageId) && $clientMessageId !== '' ? $clientMessageId : null;

        $updated = $this->messageEdits->editByMessageId(
            $request->user(),
            $message,
            (string) $request->validated('body'),
            $clientMessageId,
        );

        return response()->json(
            $this->messageResource($request->user(), $updated->fresh(['replyTo', 'reactions']) ?? $updated),
        );
    }

    public function editMessageByClientId(ChatEditMessageByClientIdRequest $request): JsonResponse
    {
        $session = $this->chatService->requireSession((int) $request->validated('session_id'));

        $result = $this->messageEdits->editByClientMessageId(
            $request->user(),
            $session,
            (string) $request->validated('client_message_id'),
            (string) $request->validated('body'),
        );

        if (is_array($result)) {
            return response()->json($result);
        }

        return response()->json(
            $this->messageResource($request->user(), $result->fresh(['replyTo', 'reactions']) ?? $result),
        );
    }

    public function openMediaView(Request $request, ChatMessage $message): JsonResponse
    {
        $this->mediaViews->openView($request->user(), $message);

        return response()->json(
            $this->messageResource($request->user(), $message->fresh(['replyTo', 'reactions'])),
        );
    }

    public function closeMediaView(ChatCloseMediaViewRequest $request, ChatMessage $message): JsonResponse
    {
        $this->mediaViews->closeView(
            $request->user(),
            $message,
            $request->elapsedMs(),
        );

        return response()->json(
            $this->messageResource($request->user(), $message->fresh(['replyTo', 'reactions'])),
        );
    }

    private function messageResource(User $user, ChatMessage $message): ChatMessageResource
    {
        $inbox = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $message->session_id)
            ->first();

        return new ChatMessageResource($message, $inbox, $user);
    }

    public function suggestReply(Request $request, ChatSession $session): JsonResponse
    {
        $this->chatService->getSession($request->user(), $session);
        $text = $this->aiSuggestion->suggestReply($request->user(), $session);

        return response()->json(['data' => ['text' => $text]]);
    }
}
