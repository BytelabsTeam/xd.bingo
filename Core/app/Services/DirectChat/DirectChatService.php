<?php

namespace App\Services\DirectChat;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\Chat\MessagePayload;
use App\DTO\DirectChat\SendDirectChatMessageData;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatMessageAcceptedResource;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatService;
use App\Services\Profile\PrimaryFaceGate;
use App\Support\ApiErrorCode;

class DirectChatService
{
    public function __construct(
        private readonly BlockCheckerInterface $blocks,
        private readonly DirectMessageSessionResolver $sessions,
        private readonly DirectChatGateService $gate,
        private readonly ChatService $chat,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function sendMessage(User $sender, SendDirectChatMessageData $data): ChatMessageAcceptedResource
    {
        $this->primaryFaceGate->assertReady($sender);

        $target = User::query()->findOrFail($data->targetUserId);

        if ((int) $sender->id === (int) $target->id) {
            throw new BusinessRuleException(
                'You cannot send a message to yourself.',
                ApiErrorCode::DirectChatSelfMessage,
            );
        }

        $this->blocks->assertNotBlocked($sender, $target);

        [$memberOneId, $memberTwoId] = $sender->id < $target->id
            ? [$sender->id, $target->id]
            : [$target->id, $sender->id];

        $existing = ChatSession::query()
            ->directChat()
            ->where('member_one_id', $memberOneId)
            ->where('member_two_id', $memberTwoId)
            ->first();

        $session = $this->sessions->resolveOrCreateSession($sender, $target, $sender);

        if ($existing !== null) {
            $this->gate->assertAndChargeForDirectChatApi($sender, $session, $target);
        }

        $payload = new MessagePayload(
            contentType: $data->contentType,
            body: $data->body,
            mediaRef: $data->mediaRef,
            mediaKind: $data->mediaKind,
            replyToMessageId: $data->replyToMessageId,
            clientMessageId: $data->clientMessageId,
            replyToClientMessageId: $data->replyToClientMessageId,
        );

        return $this->chat->sendMessage($sender, $session, $payload, allowPendingDirectChatInitiator: true);
    }

    public function resolveOrCreateSession(User $a, User $b, ?User $payer = null): ChatSession
    {
        return $this->sessions->resolveOrCreateSession($a, $b, $payer);
    }
}
