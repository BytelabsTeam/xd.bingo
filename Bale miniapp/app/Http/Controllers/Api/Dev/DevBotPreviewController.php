<?php

namespace App\Http\Controllers\Api\Dev;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Http\Controllers\Api\ApiController;
use App\Support\DevExternalUserId;
use App\Services\Conversation\ConversationOrchestrator;
use App\Services\MiniApp\RecordingTelegramMessenger;
use App\Services\Telegram\TelegramUpdateParser;
use App\DTO\Telegram\TelegramUpdateData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DevBotPreviewController extends ApiController
{
    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramUpdateParser $parser,
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function show(Request $request): JsonResponse
    {
        if (! config('app.debug')) {
            abort(404);
        }

        $externalUserId = DevExternalUserId::resolve($request);

        $conversation = $this->conversations->findByExternalUserId($externalUserId);

        return $this->success([
            'external_user_id' => $externalUserId,
            'state' => $conversation?->state,
            'context' => $conversation?->context,
            'core_user_id' => $conversation?->core_user_id,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! config('app.debug')) {
            abort(404);
        }

        $externalUserId = DevExternalUserId::resolve($request);

        $recording = new RecordingTelegramMessenger($this->telegram);
        app()->instance(TelegramMessengerInterface::class, $recording);

        $update = $this->buildUpdate($request, $externalUserId);
        app(ConversationOrchestrator::class)->process($update);

        $conversation = $this->conversations->findByExternalUserId($externalUserId);

        return $this->success([
            'external_user_id' => $externalUserId,
            'state' => $conversation?->state,
            'context' => $conversation?->context,
            'core_user_id' => $conversation?->core_user_id,
            'messages' => $recording->messages(),
            'callback_answers' => $recording->callbackAnswers(),
        ]);
    }

    protected function buildUpdate(Request $request, string $externalUserId): TelegramUpdateData
    {
        $text = $request->input('text');
        $callbackData = $request->input('callback_data');

        if (is_string($callbackData) && $callbackData !== '') {
            return new TelegramUpdateData(
                updateId: (int) microtime(true),
                type: 'callback_query',
                externalUserId: $externalUserId,
                text: null,
                callbackQueryId: 'dev-callback-'.uniqid(),
                callbackData: $callbackData,
                messageId: 1,
                replyToMessageId: null,
                startPayload: null,
                hasUnsupportedMedia: false,
                raw: [],
                from: ['id' => (int) $externalUserId, 'first_name' => 'Dev'],
                chat: ['id' => (int) $externalUserId, 'type' => 'private'],
            );
        }

        if (is_array($request->input('update'))) {
            $parsed = $this->parser->parse($request->input('update'));
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return new TelegramUpdateData(
            updateId: (int) microtime(true),
            type: 'message',
            externalUserId: $externalUserId,
            text: is_string($text) ? $text : '/start',
            callbackQueryId: null,
            callbackData: null,
            messageId: (int) microtime(true),
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => (int) $externalUserId, 'first_name' => 'Dev'],
            chat: ['id' => (int) $externalUserId, 'type' => 'private'],
        );
    }
}
