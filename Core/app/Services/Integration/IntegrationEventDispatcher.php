<?php

namespace App\Services\Integration;

use App\DTO\Integration\IntegrationDeliveryResult;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use App\Services\Chat\ChatPartnerVisibilityResolver;
use App\Services\Notification\MemberNotificationService;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

class IntegrationEventDispatcher
{
    public function __construct(
        private readonly IntegrationConfig $integrationConfig,
        private readonly MemberNotificationService $notifications,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly NahsenasMetrics $metrics,
        private readonly ChatMediaService $chatMedia,
        private readonly IntegrationWebhookClient $webhookClient,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatchToAllLinkedPlatforms(MemberEventType $eventType, User $user, array $data = []): IntegrationDeliveryResult
    {
        $notification = $this->notifications->emit($eventType, $user, $data);
        $this->realtime->notification($notification, $user);

        $user->loadMissing('platforms');

        $result = IntegrationDeliveryResult::skipped();

        foreach ($user->platforms as $link) {
            if ($link->platform === Platform::Web) {
                continue;
            }

            $result = $result->mergeWorst(
                $this->dispatchWebhook($link->platform, $link->external_user_id, $eventType, $data),
            );
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function dispatchChatMessage(User $recipient, ChatMessage $message, array $extra = []): IntegrationDeliveryResult
    {
        $session = ChatSession::query()->find($message->session_id);

        if ($session) {
            $inbox = MemberChatInbox::query()
                ->where('user_id', $recipient->id)
                ->where('session_id', $session->id)
                ->first();

            $this->realtime->chatMessage($session, $message, $recipient, $inbox);
        }

        return $this->dispatchChatMessageNotificationAndWebhook($recipient, $message, $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function dispatchChatMessageNotificationAndWebhook(
        User $recipient,
        ChatMessage $message,
        array $extra = [],
        bool $queueWebhookOnly = false,
    ): IntegrationDeliveryResult {
        $mediaViewService = app(\App\Services\Chat\ChatMediaViewService::class);
        $mediaState = $mediaViewService->resolveMediaState($recipient, $message);
        $mediaUrl = $mediaViewService->resolveMediaUrl($recipient, $message, $mediaState);

        $payload = array_merge([
            'message_id' => $message->id,
            'session_id' => $message->session_id,
            'content_type' => $message->content_type->value,
            'body' => $message->body,
            'media_ref' => $message->media_ref,
            'media_kind' => $message->media_kind?->value,
            'media_view_mode' => $message->media_view_mode?->value ?? 'Normal',
            'media_state' => $mediaState->value,
            'media_url' => $mediaUrl,
            'system_event' => $message->system_event,
            'sender_id' => $message->sender_id,
            'sender_display_name' => $this->resolveSenderDisplayName($recipient, $message),
            'created_at' => $message->created_at?->toIso8601String(),
        ], $extra);

        $notification = $this->notifications->emit(MemberEventType::ChatMessageReceived, $recipient, $payload);
        $this->realtime->notification($notification, $recipient);

        $active = $recipient->active_platform;

        if ($active === null || $active === Platform::Web) {
            return IntegrationDeliveryResult::skipped();
        }

        $link = $recipient->platforms()
            ->where('platform', $active)
            ->first();

        if (! $link) {
            return IntegrationDeliveryResult::skipped();
        }

        return $this->dispatchWebhook(
            $active,
            $link->external_user_id,
            MemberEventType::ChatMessageReceived,
            $payload,
            queueOnly: $queueWebhookOnly,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatchWebhookToActivePlatform(
        User $recipient,
        MemberEventType $eventType,
        array $payload,
        bool $queueOnly = false,
    ): IntegrationDeliveryResult {
        $active = $recipient->active_platform;

        if ($active === null || $active === Platform::Web) {
            return IntegrationDeliveryResult::skipped();
        }

        $link = $recipient->platforms()
            ->where('platform', $active)
            ->first();

        if (! $link) {
            return IntegrationDeliveryResult::skipped();
        }

        return $this->dispatchWebhook(
            $active,
            $link->external_user_id,
            $eventType,
            $payload,
            queueOnly: $queueOnly,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatchWebhookToLink(
        Platform $platform,
        string $externalUserId,
        MemberEventType $eventType,
        array $data,
        bool $queueOnly = false,
    ): IntegrationDeliveryResult {
        if ($platform === Platform::Web) {
            return IntegrationDeliveryResult::skipped();
        }

        return $this->dispatchWebhook(
            $platform,
            $externalUserId,
            $eventType,
            $data,
            queueOnly: $queueOnly,
        );
    }

    /**
     * Visibility-aware name the recipient is allowed to see for the message sender
     * (same rules as inbox / session partner). Null when anonymous or unknown.
     */
    private function resolveSenderDisplayName(User $recipient, ChatMessage $message): ?string
    {
        $senderId = (int) ($message->sender_id ?? 0);
        if ($senderId <= 0 || $message->session_id === null) {
            return null;
        }

        $session = ChatSession::query()->find($message->session_id);
        if (! $session) {
            return User::query()->whereKey($senderId)->value('display_name');
        }

        $resolved = app(ChatPartnerVisibilityResolver::class)->resolve($session, $recipient);
        if ((int) ($resolved['partner_user_id'] ?? 0) === $senderId) {
            $name = $resolved['display_name'] ?? null;

            return is_string($name) && trim($name) !== '' ? trim($name) : null;
        }

        $name = User::query()->whereKey($senderId)->value('display_name');

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function dispatchWebhook(
        Platform $platform,
        string $externalUserId,
        MemberEventType $eventType,
        array $data,
        bool $queueOnly = false,
    ): IntegrationDeliveryResult {
        $url = $this->integrationConfig->webhookUrl($platform);

        if ($url === null) {
            return IntegrationDeliveryResult::skipped();
        }

        $payload = new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: $eventType,
            platform: $platform,
            externalUserId: $externalUserId,
            occurredAt: now()->toIso8601String(),
            data: $data,
        );

        if ($this->metrics->enabled()) {
            $this->metrics->incrementIntegrationWebhookDispatched(
                strtolower($platform->value),
                $eventType->value,
            );
        }

        $platformKey = strtolower($platform->value);

        if ($queueOnly) {
            DispatchIntegrationWebhookJob::dispatch($url, $payload);

            return IntegrationDeliveryResult::queued();
        }

        try {
            $status = $this->webhookClient->post($url, $payload, $platform->value);
        } catch (ConnectionException) {
            DispatchIntegrationWebhookJob::dispatch($url, $payload);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementIntegrationWebhookSyncFailure($platformKey, $eventType->value);
            }

            return IntegrationDeliveryResult::queuedForRetry();
        }

        if ($status >= 400) {
            DispatchIntegrationWebhookJob::dispatch($url, $payload);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementIntegrationWebhookSyncFailure($platformKey, $eventType->value);
            }

            return IntegrationDeliveryResult::queuedForRetry();
        }

        return IntegrationDeliveryResult::delivered();
    }
}
