<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Services\MiniApp\Chat\ChatPresenceStore;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use Illuminate\Support\Facades\Log;

/**
 * Chat lives primarily in the Mini App (live over core Reverb). For an
 * incoming message the bot sends a two-message push (emoji, then sender +
 * preview) with quick-reply + Mini App deep-link buttons.
 *
 * Contract 5.21.0: when the recipient still has a pending DirectChat gate
 * (`show_accept_prompt`), omit quick-reply (composer is blocked) and deep-link
 * to the Mini App accept UI instead.
 */
class DeliverChatMessageHandler implements MemberEventHandlerInterface
{
    /** Prefix for inline quick-reply callbacks: `cr:{sessionId}:{messageId}`. */
    public const REPLY_CALLBACK_PREFIX = 'cr:';

    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly ProfileClientInterface $profile,
        private readonly ChatClientInterface $chat,
        private readonly ChatPresenceStore $presence,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ChatMessageReceived;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $data = $payload->data;
        $contentType = (string) ($data['content_type'] ?? MessageContentType::Text->value);
        $sessionId = (int) ($data['session_id'] ?? 0);
        $senderId = (int) ($data['sender_id'] ?? 0);

        // System lines (e.g. MatchFound) are owned by their dedicated handlers.
        if ($contentType === MessageContentType::System->value) {
            return;
        }

        if ($sessionId > 0 && $this->presence->isViewing($payload->externalUserId, $sessionId)) {
            Log::channel('chat')->info('chat.notify.skipped_presence', [
                'session_id' => $sessionId,
                'recipient' => substr(hash('sha256', $payload->externalUserId), 0, 12),
            ]);

            return;
        }

        Log::channel('chat')->info('chat.notify.incoming', [
            'session_id' => $sessionId,
            'content_type' => $contentType,
            'recipient' => substr(hash('sha256', $payload->externalUserId), 0, 12),
        ]);

        $chatId = $payload->externalUserId;
        $sessionPayload = $sessionId > 0
            ? $this->fetchSession($chatId, $sessionId)
            : null;
        $showAcceptPrompt = $this->sessionShowsAcceptPrompt($sessionPayload);
        $senderName = $this->resolveSenderName($chatId, $senderId, $sessionId, $data, $sessionPayload);

        $this->telegram->sendMessage($chatId, BotMessages::chatMessageEmoji($contentType));

        $messageId = (int) ($data['message_id'] ?? 0);
        $buttons = [];

        // Pending DirectChat gate: quick-reply would hit direct_chat.awaiting_acceptance.
        if (! $showAcceptPrompt && $sessionId > 0 && $messageId > 0) {
            $buttons[] = [[
                'text' => BotMessages::replyToChatButton(),
                'callback_data' => self::REPLY_CALLBACK_PREFIX.$sessionId.':'.$messageId,
            ]];
        }

        $actionRow = [];
        if ($senderId > 0) {
            $actionRow[] = $this->keyboard->webAppInlineButton(
                BotMessages::viewProfileButton(),
                $this->miniAppUrls->buildProfile($senderId),
            );
        }
        if ($sessionId > 0) {
            $actionRow[] = $this->keyboard->webAppInlineButton(
                $showAcceptPrompt
                    ? BotMessages::viewDirectChatRequestButton()
                    : BotMessages::openChatButton(),
                $this->miniAppUrls->buildChat($sessionId),
            );
        }
        if ($actionRow !== []) {
            $buttons[] = $actionRow;
        }

        $messageBody = trim((string) ($data['body'] ?? ''));

        $body = $showAcceptPrompt
            ? BotMessages::directChatPendingRequest($senderName, $contentType, $messageBody)
            : BotMessages::chatMessage($senderName, $contentType, $messageBody);

        $params = $buttons !== [] ? ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)] : [];
        $params['parse_mode'] = 'HTML';

        $this->telegram->sendMessage($chatId, $body, $params);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchSession(string $externalUserId, int $sessionId): ?array
    {
        try {
            $session = $this->chat->chatSession($externalUserId, $sessionId);

            return is_array($session) ? $session : null;
        } catch (\Throwable $e) {
            Log::channel('chat')->info('chat.notify.session_lookup_failed', [
                'session_id' => $sessionId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function sessionShowsAcceptPrompt(?array $session): bool
    {
        if ($session === null) {
            return false;
        }

        $gate = $session['direct_chat_gate'] ?? null;
        if (! is_array($gate)) {
            return false;
        }

        return (bool) ($gate['show_accept_prompt'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $session
     */
    private function resolveSenderName(
        string $externalUserId,
        int $senderId,
        int $sessionId,
        array $data,
        ?array $session = null,
    ): string {
        // Prefer Core's visibility-aware name on the webhook (no extra HTTP).
        if (array_key_exists('sender_display_name', $data)) {
            $fromWebhook = trim((string) ($data['sender_display_name'] ?? ''));

            return $fromWebhook !== '' ? $fromWebhook : BotMessages::anonymousUserName();
        }

        if ($session !== null) {
            $partner = is_array($session['partner'] ?? null) ? $session['partner'] : [];
            $name = trim((string) ($partner['display_name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
            if (strtolower((string) ($partner['visibility'] ?? '')) === 'anonymous') {
                return BotMessages::anonymousUserName();
            }
        } elseif ($sessionId > 0) {
            try {
                $fetched = $this->chat->chatSession($externalUserId, $sessionId);
                $partner = is_array($fetched['partner'] ?? null) ? $fetched['partner'] : [];
                $name = trim((string) ($partner['display_name'] ?? ''));
                if ($name !== '') {
                    return $name;
                }
                if (strtolower((string) ($partner['visibility'] ?? '')) === 'anonymous') {
                    return BotMessages::anonymousUserName();
                }
            } catch (\Throwable) {
                // Fall through to public profile.
            }
        }

        if ($senderId <= 0) {
            return BotMessages::defaultUserName();
        }

        try {
            $profile = $this->profile->getPublicProfile($externalUserId, $senderId);
            if (! isset($profile['display_name']) && isset($profile['data']) && is_array($profile['data'])) {
                $profile = $profile['data'];
            }
            $name = trim((string) ($profile['display_name'] ?? ''));

            return $name !== '' ? $name : BotMessages::defaultUserName();
        } catch (\Throwable $e) {
            Log::channel('chat')->warning('chat.notify.sender_name_failed', [
                'sender_id' => $senderId,
                'session_id' => $sessionId > 0 ? $sessionId : null,
                'error' => $e->getMessage(),
            ]);

            return BotMessages::defaultUserName();
        }
    }
}
