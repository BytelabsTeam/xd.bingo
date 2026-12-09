<?php

namespace App\Services\Chat;

use App\Enums\MediaKind;
use App\Enums\MediaState;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Jobs\PersistChatMediaViewJob;
use App\Models\ChatMessage;
use App\Models\ChatMessageMediaView;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ChatMediaViewService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatMediaService $media,
        private readonly ChatInboxService $inbox,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    public function isRestrictedMedia(ChatMessage $message): bool
    {
        if ($message->content_type !== MessageContentType::Media) {
            return false;
        }

        $kind = $message->media_kind;
        if ($kind !== MediaKind::Image && $kind !== MediaKind::Video) {
            return false;
        }

        return ($message->media_view_mode ?? MediaViewMode::Normal) !== MediaViewMode::Normal;
    }

    public function resolveMediaState(User $viewer, ChatMessage $message): MediaState
    {
        $views = ChatMessageMediaView::query()
            ->where('message_id', $message->id)
            ->get();

        return $this->resolveMediaStateFromViews($viewer, $message, $views);
    }

    /**
     * @param  Collection<int, ChatMessage>  $messages
     * @return array<int, MediaState>
     */
    public function resolveMediaStatesForMessages(User $viewer, Collection $messages): array
    {
        if ($messages->isEmpty()) {
            return [];
        }

        $viewsByMessage = ChatMessageMediaView::query()
            ->whereIn('message_id', $messages->pluck('id')->all())
            ->get()
            ->groupBy('message_id');

        $states = [];

        foreach ($messages as $message) {
            $states[$message->id] = $this->resolveMediaStateFromViews(
                $viewer,
                $message,
                $viewsByMessage->get($message->id, collect()),
            );
        }

        return $states;
    }

    /**
     * @param  Collection<int, ChatMessageMediaView>  $views
     */
    private function resolveMediaStateFromViews(
        User $viewer,
        ChatMessage $message,
        Collection $views,
    ): MediaState {
        if ($message->content_type !== MessageContentType::Media || ! $message->media_ref) {
            return MediaState::Available;
        }

        if (! $this->isRestrictedMedia($message)) {
            return MediaState::Available;
        }

        if ($viewer->is_admin) {
            return MediaState::Available;
        }

        if ($message->sender_id === $viewer->id) {
            return $this->resolveRecipientViewStateFromViews($message, $views) === 'expired'
                ? MediaState::Expired
                : MediaState::Available;
        }

        $view = $views->firstWhere('viewer_user_id', $viewer->id);

        if ($view?->expired_at !== null) {
            return MediaState::Expired;
        }

        if ($view?->opened_at !== null && $view->closed_at === null) {
            return MediaState::Open;
        }

        return MediaState::Locked;
    }

    public function resolveMediaUrl(User $viewer, ChatMessage $message, MediaState $state): ?string
    {
        if (! $message->media_ref) {
            return null;
        }

        if ($state === MediaState::Expired || $state === MediaState::Locked) {
            return null;
        }

        if ($state === MediaState::Open) {
            $ttl = (int) config('nahsenas.chat_media.timed_view_url_ttl_seconds', 30);

            return $this->media->signedUrl($message->media_ref, $ttl);
        }

        return $this->media->signedUrl($message->media_ref);
    }

    public function resolveThumbnailUrl(User $viewer, ChatMessage $message, MediaState $state): ?string
    {
        if (! $message->media_ref || $message->media_kind !== MediaKind::Image) {
            return null;
        }

        if ($state === MediaState::Expired || $state === MediaState::Locked) {
            return null;
        }

        $thumbRef = $this->media->resolveThumbnailRef($message->media_ref);
        if ($thumbRef === null) {
            return null;
        }

        if ($state === MediaState::Open) {
            $ttl = (int) config('nahsenas.chat_media.timed_view_url_ttl_seconds', 30);

            return $this->media->signedUrl($thumbRef, $ttl);
        }

        return $this->media->signedUrl($thumbRef);
    }

    public function acceptOpenView(User $viewer, ChatSession $session, ChatMessage $message): void
    {
        $this->access->assertCanAccessSession($viewer, $session);

        if ($message->sender_id !== $viewer->id) {
            $this->broadcastMessageUpdate($viewer, $message->fresh(['replyTo', 'reactions']));
        }

        PersistChatMediaViewJob::dispatch($viewer->id, $message->id, 'open');
    }

    public function acceptCloseView(
        User $viewer,
        ChatSession $session,
        ChatMessage $message,
        ?int $elapsedMs = null,
    ): void {
        $this->access->assertCanAccessSession($viewer, $session);

        if ($message->sender_id !== $viewer->id) {
            $this->broadcastMessageUpdate($viewer, $message->fresh(['replyTo', 'reactions']));
        }

        PersistChatMediaViewJob::dispatch($viewer->id, $message->id, 'close', $elapsedMs);
    }

    public function openView(User $viewer, ChatMessage $message, bool $broadcast = true): void
    {
        $session = $message->session()->firstOrFail();
        $this->access->assertCanAccessSession($viewer, $session);

        if (! $this->isRestrictedMedia($message)) {
            throw new BusinessRuleException(
                'This media does not require opening.',
                ApiErrorCode::ChatMediaViewNotRestricted,
            );
        }

        if ($message->sender_id === $viewer->id) {
            return;
        }

        $state = $this->resolveMediaState($viewer, $message->fresh());
        if ($state === MediaState::Expired) {
            throw new BusinessRuleException(
                'This media has expired.',
                ApiErrorCode::ChatMediaViewExpired,
            );
        }

        if ($state === MediaState::Open) {
            if ($broadcast) {
                $this->broadcastMessageUpdate($viewer, $message->fresh(['replyTo', 'reactions']));
            }

            return;
        }

        ChatMessageMediaView::query()->updateOrCreate(
            [
                'message_id' => $message->id,
                'viewer_user_id' => $viewer->id,
            ],
            [
                'opened_at' => now(),
                'closed_at' => null,
            ],
        );

        if ($broadcast) {
            $this->broadcastMessageUpdate($viewer, $message->fresh(['replyTo', 'reactions']));
        }
    }

    public function closeView(
        User $viewer,
        ChatMessage $message,
        ?int $elapsedMs = null,
        bool $broadcast = true,
    ): void {
        $session = $message->session()->firstOrFail();
        $this->access->assertCanAccessSession($viewer, $session);

        if (! $this->isRestrictedMedia($message) || $message->sender_id === $viewer->id) {
            return;
        }

        $view = $this->findView($message, $viewer);
        if (! $view || $view->expired_at !== null) {
            return;
        }

        $mode = $message->media_view_mode ?? MediaViewMode::Normal;

        if ($mode === MediaViewMode::TimedCountdown) {
            $requiredMs = ((int) ($message->media_view_duration_seconds ?? 0)) * 1000;
            if ($requiredMs > 0 && ($elapsedMs === null || $elapsedMs < $requiredMs - 500)) {
                return;
            }
        }

        $view->update([
            'closed_at' => now(),
            'expired_at' => now(),
        ]);

        $fresh = $message->fresh(['replyTo', 'reactions']);
        $this->refreshExpiredInboxPreview($fresh);
        if ($broadcast) {
            $this->broadcastMessageUpdate($viewer, $fresh);
            $this->broadcastPartnerMessageUpdate($session, $fresh, $viewer);
        }
    }

    private function findView(ChatMessage $message, User $viewer): ?ChatMessageMediaView
    {
        return ChatMessageMediaView::query()
            ->where('message_id', $message->id)
            ->where('viewer_user_id', $viewer->id)
            ->first();
    }

    private function broadcastMessageUpdate(User $viewer, ChatMessage $message): void
    {
        $inbox = MemberChatInbox::query()
            ->where('user_id', $viewer->id)
            ->where('session_id', $message->session_id)
            ->first();

        $this->realtime->messageUpdated($message, $viewer, $inbox);
    }

    private function broadcastPartnerMessageUpdate(
        ChatSession $session,
        ChatMessage $message,
        User $actingViewer,
    ): void {
        foreach ($this->access->participantUserIds($session) as $userId) {
            if ($userId === $actingViewer->id) {
                continue;
            }

            $partner = User::query()->find($userId);
            if (! $partner) {
                continue;
            }

            $inbox = MemberChatInbox::query()
                ->where('user_id', $partner->id)
                ->where('session_id', $message->session_id)
                ->first();

            $this->realtime->messageUpdated($message, $partner, $inbox);
        }
    }

    private function refreshExpiredInboxPreview(ChatMessage $message): void
    {
        $label = match ($message->media_kind?->value) {
            'Video' => 'Video expired',
            default => 'Photo expired',
        };

        MemberChatInbox::query()
            ->where('session_id', $message->session_id)
            ->where('last_message_id', $message->id)
            ->update(['last_message_preview' => Str::limit($message->body ?? $label, 200, '')]);

        $session = $message->session()->first();
        if ($session) {
            $this->inbox->broadcastInboxesForMessage($message);
        }
    }

    public function resolveRecipientViewState(ChatMessage $message): ?string
    {
        if (! $this->isRestrictedMedia($message)) {
            return null;
        }

        $views = ChatMessageMediaView::query()
            ->where('message_id', $message->id)
            ->get();

        return $this->resolveRecipientViewStateFromViews($message, $views);
    }

    /**
     * @param  Collection<int, ChatMessageMediaView>  $views
     */
    private function resolveRecipientViewStateFromViews(ChatMessage $message, Collection $views): ?string
    {
        if (! $this->isRestrictedMedia($message)) {
            return null;
        }

        $view = $views->first(
            fn (ChatMessageMediaView $row): bool => (int) $row->viewer_user_id !== (int) $message->sender_id,
        );

        if ($view === null) {
            return 'pending';
        }

        if ($view->expired_at !== null) {
            return 'expired';
        }

        if ($view->opened_at !== null && $view->closed_at === null) {
            return 'open';
        }

        return 'pending';
    }
}
