<?php

namespace App\Services\Chat;

use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\ReadModels\RedisReadModelStore;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatInboxService
{
    public function __construct(
        private readonly ChatPartnerVisibilityResolver $visibility,
        private readonly ChatReactionSummaryBuilder $reactionSummary,
        private readonly ChatSessionAccessGuard $access,
        private readonly RedisReadModelStore $readModels,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    /**
     * Hot-path inbox sync for chat send — batched queries for low-latency 201 responses.
     */
    public function syncInboxForNewMessage(ChatSession $session, ChatMessage $message, int $senderId): ?MemberChatInbox
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        $participantIds = $this->access->participantUserIds($session);
        if ($participantIds === []) {
            return null;
        }

        $lastMessageAt = $message->created_at ?? $session->last_message_at ?? $session->started_at;
        if ($lastMessageAt === null) {
            return null;
        }

        $preview = $this->buildPreview($message);
        $now = now();

        $viewersById = $this->resolveParticipants($session, $participantIds);

        $upsertRows = [];

        foreach ($participantIds as $userId) {
            $viewer = $viewersById[$userId] ?? null;
            if (! $viewer) {
                continue;
            }

            $partner = $this->visibility->resolve($session, $viewer);

            $upsertRows[] = [
                'user_id' => $userId,
                'session_id' => $session->id,
                'product_line' => $session->product_line->value,
                'last_message_at' => $lastMessageAt,
                'last_message_id' => $message->id,
                'last_message_preview' => $preview,
                'partner_user_id' => $partner['partner_user_id'],
                'partner_display_name' => $partner['display_name'],
                'partner_visibility' => $partner['visibility']->value,
                'unread_count' => $userId === $senderId ? 0 : 1,
                'is_active' => false,
                'pinned_at' => null,
                'last_message_reactions_summary' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($upsertRows !== []) {
            $this->bulkUpsertInboxForNewMessage($upsertRows, $senderId);
        }

        $senderPayload = collect($upsertRows)->firstWhere('user_id', $senderId);

        if ($senderPayload === null) {
            return null;
        }

        $row = new MemberChatInbox;
        $row->forceFill($senderPayload);
        $row->exists = true;

        return $row;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function bulkUpsertInboxForNewMessage(array $rows, int $senderId): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->bulkUpsertInboxForNewMessageSqlite($rows, $senderId);

            return;
        }

        $this->bulkUpsertInboxForNewMessageMysql($rows, $senderId);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function bulkUpsertInboxForNewMessageMysql(array $rows, int $senderId): void
    {
        [$placeholders, $bindings] = $this->inboxUpsertPlaceholdersAndBindings($rows);
        $bindings[] = $senderId;

        $sql = 'INSERT INTO member_chat_inbox (
            user_id, session_id, product_line, last_message_at, last_message_id,
            last_message_preview, partner_user_id, partner_display_name, partner_visibility,
            is_active, pinned_at, unread_count, last_message_reactions_summary, created_at, updated_at
        ) VALUES '.implode(', ', $placeholders).'
        ON DUPLICATE KEY UPDATE
            product_line = VALUES(product_line),
            last_message_at = VALUES(last_message_at),
            last_message_id = VALUES(last_message_id),
            last_message_preview = VALUES(last_message_preview),
            partner_user_id = VALUES(partner_user_id),
            partner_display_name = VALUES(partner_display_name),
            partner_visibility = VALUES(partner_visibility),
            last_message_reactions_summary = VALUES(last_message_reactions_summary),
            updated_at = VALUES(updated_at),
            deleted_at = NULL,
            unread_count = IF(user_id = ?, unread_count, unread_count + 1)';

        DB::affectingStatement($sql, $bindings);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function bulkUpsertInboxForNewMessageSqlite(array $rows, int $senderId): void
    {
        [$placeholders, $bindings] = $this->inboxUpsertPlaceholdersAndBindings($rows);
        $bindings[] = $senderId;

        $sql = 'INSERT INTO member_chat_inbox (
            user_id, session_id, product_line, last_message_at, last_message_id,
            last_message_preview, partner_user_id, partner_display_name, partner_visibility,
            is_active, pinned_at, unread_count, last_message_reactions_summary, created_at, updated_at
        ) VALUES '.implode(', ', $placeholders).'
        ON CONFLICT(user_id, session_id) DO UPDATE SET
            product_line = excluded.product_line,
            last_message_at = excluded.last_message_at,
            last_message_id = excluded.last_message_id,
            last_message_preview = excluded.last_message_preview,
            partner_user_id = excluded.partner_user_id,
            partner_display_name = excluded.partner_display_name,
            partner_visibility = excluded.partner_visibility,
            last_message_reactions_summary = excluded.last_message_reactions_summary,
            updated_at = excluded.updated_at,
            deleted_at = NULL,
            unread_count = CASE WHEN member_chat_inbox.user_id = ? THEN member_chat_inbox.unread_count ELSE member_chat_inbox.unread_count + 1 END';

        DB::affectingStatement($sql, $bindings);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function inboxUpsertPlaceholdersAndBindings(array $rows): array
    {
        $placeholders = [];
        $bindings = [];

        foreach ($rows as $row) {
            $placeholders[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $bindings[] = $row['user_id'];
            $bindings[] = $row['session_id'];
            $bindings[] = $row['product_line'];
            $bindings[] = $row['last_message_at'];
            $bindings[] = $row['last_message_id'];
            $bindings[] = $row['last_message_preview'];
            $bindings[] = $row['partner_user_id'];
            $bindings[] = $row['partner_display_name'];
            $bindings[] = $row['partner_visibility'];
            $bindings[] = $row['is_active'] ? 1 : 0;
            $bindings[] = $row['pinned_at'];
            $bindings[] = $row['unread_count'];
            $bindings[] = $row['last_message_reactions_summary'];
            $bindings[] = $row['created_at'];
            $bindings[] = $row['updated_at'];
        }

        return [$placeholders, $bindings];
    }

    public function upsertForSession(ChatSession $session, ?ChatMessage $message = null, bool $broadcast = true): void
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        foreach ($this->access->participantUserIds($session) as $userId) {
            $viewer = $this->resolveParticipant($session, $userId);
            if (! $viewer) {
                continue;
            }

            $this->upsertRow($session, $viewer, $message);

            if ($broadcast) {
                $this->broadcastInboxRow($viewer, $session);
            }
        }

        if ($message !== null) {
            $this->incrementUnreadForRecipients($session, $message->sender_id);
        }
    }

    /**
     * Recompute inbox last-message fields after a delete (no unread increment).
     */
    public function resyncLastMessage(ChatSession $session, ?ChatMessage $message = null): void
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        if ($message !== null) {
            $session->update(['last_message_at' => $message->created_at ?? $session->last_message_at]);
        }

        foreach ($this->access->participantUserIds($session) as $userId) {
            $viewer = $this->resolveParticipant($session, $userId);
            if (! $viewer) {
                continue;
            }

            $this->upsertRow($session, $viewer, $message);
            $this->broadcastInboxRow($viewer, $session);
        }
    }

    public function refreshVisibilityForSession(ChatSession $session): void
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        foreach ($this->access->participantUserIds($session) as $userId) {
            $viewer = $this->resolveParticipant($session, $userId);
            if (! $viewer) {
                continue;
            }

            $partner = $this->visibility->resolve($session, $viewer);

            MemberChatInbox::query()
                ->where('user_id', $viewer->id)
                ->where('session_id', $session->id)
                ->update([
                    'partner_user_id' => $partner['partner_user_id'],
                    'partner_display_name' => $partner['display_name'],
                    'partner_visibility' => $partner['visibility'],
                ]);
        }
    }

    /**
     * @return LengthAwarePaginator<MemberChatInbox>
     */
    public function listForUser(User $user, int $perPage = 30, ?int $page = null): LengthAwarePaginator
    {
        $this->primaryFaceGate->assertReady($user);

        $query = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->whereNotNull('last_message_at')
            ->with(['lastMessage', 'session'])
            ->orderByRaw('CASE WHEN pinned_at IS NOT NULL THEN 0 ELSE 1 END')
            ->orderByDesc('pinned_at')
            ->orderByDesc('last_message_at');

        if ($page !== null) {
            return $query->paginate($perPage, ['*'], 'page', max(1, $page));
        }

        return $query->paginate($perPage);
    }

    public function pin(User $user, ChatSession $session): MemberChatInbox
    {
        $row = $this->findParticipantRow($user, $session);

        $row->update(['pinned_at' => now()]);

        return $row->fresh(['lastMessage']);
    }

    public function unpin(User $user, ChatSession $session): MemberChatInbox
    {
        $row = $this->findParticipantRow($user, $session);

        $row->update(['pinned_at' => null]);

        return $row->fresh(['lastMessage']);
    }

    public function mute(User $user, ChatSession $session): MemberChatInbox
    {
        $row = $this->findParticipantRow($user, $session);

        $row->update(['muted_at' => now()]);

        return $row->fresh(['lastMessage']);
    }

    public function unmute(User $user, ChatSession $session): MemberChatInbox
    {
        $row = $this->findParticipantRow($user, $session);

        $row->update(['muted_at' => null]);

        return $row->fresh(['lastMessage']);
    }

    public function backfillAll(): int
    {
        $count = 0;

        ChatSession::query()
            ->whereNotNull('last_message_at')
            ->orderBy('id')
            ->chunkById(100, function ($sessions) use (&$count): void {
                foreach ($sessions as $session) {
                    $latest = ChatMessage::query()
                        ->where('session_id', $session->id)
                        ->orderByDesc('id')
                        ->first();

                    $this->upsertForSession($session, $latest);
                    $count++;
                }
            });

        return $count;
    }

    private function upsertRow(ChatSession $session, User $viewer, ?ChatMessage $message): void
    {
        $lastMessageAt = $message?->created_at ?? $session->last_message_at ?? $session->started_at;

        if ($lastMessageAt === null) {
            return;
        }

        $partner = $this->visibility->resolve($session, $viewer);

        $existing = MemberChatInbox::withTrashed()
            ->where('user_id', $viewer->id)
            ->where('session_id', $session->id)
            ->first();

        $preview = $message
            ? $this->buildPreview($message)
            : ($existing?->last_message_preview);

        $lastMessageId = $message?->id ?? $existing?->last_message_id;

        if ($message === null && ! $existing) {
            $latest = ChatMessage::query()
                ->where('session_id', $session->id)
                ->orderByDesc('id')
                ->first();

            if ($latest) {
                $preview = $this->buildPreview($latest);
                $lastMessageId = $latest->id;
            }
        }

        $payload = [
            'product_line' => $session->product_line,
            'last_message_at' => $lastMessageAt,
            'last_message_id' => $lastMessageId,
            'last_message_preview' => $preview,
            'partner_user_id' => $partner['partner_user_id'],
            'partner_display_name' => $partner['display_name'],
            'partner_visibility' => $partner['visibility'],
            'pinned_at' => $existing?->pinned_at,
            'muted_at' => $existing?->muted_at,
        ];

        if ($message !== null) {
            $payload['last_message_reactions_summary'] = null;
        }

        if ($existing !== null) {
            if ($existing->trashed()) {
                $existing->restore();
            }
            $existing->fill($payload)->save();
        } else {
            MemberChatInbox::query()->create([
                'user_id' => $viewer->id,
                'session_id' => $session->id,
                ...$payload,
            ]);
        }

        $this->maybeUpdateRecentSessionCache($viewer->id, $session->id, $lastMessageAt, $existing?->last_message_at);
    }

    private function maybeUpdateRecentSessionCache(
        int $userId,
        int $sessionId,
        $lastMessageAt,
        $previousLastMessageAt,
    ): void {
        if ($previousLastMessageAt !== null && $previousLastMessageAt >= $lastMessageAt) {
            return;
        }

        $currentRecentId = $this->readModels->getRecentSessionId($userId);
        if ($currentRecentId === $sessionId) {
            return;
        }

        $latestRow = MemberChatInbox::query()
            ->where('user_id', $userId)
            ->whereNotNull('last_message_at')
            ->orderByDesc('last_message_at')
            ->first();

        if ($latestRow && (int) $latestRow->session_id === $sessionId) {
            $this->readModels->setRecentSessionId($userId, $sessionId);
        }
    }

    public function refreshReactionsSummaryForMessage(ChatMessage $message): void
    {
        $sessionId = $message->session_id;

        MemberChatInbox::query()
            ->where('session_id', $sessionId)
            ->where('last_message_id', $message->id)
            ->get()
            ->each(function (MemberChatInbox $row): void {
                $row->update([
                    'last_message_reactions_summary' => $this->reactionSummary->buildForMessage(
                        (int) $row->last_message_id,
                        $row->user_id,
                    ),
                ]);
            });
    }

    public function broadcastInboxesForSession(ChatSession $session): void
    {
        foreach ($this->access->participantUserIds($session) as $userId) {
            $viewer = User::query()->find($userId);
            if ($viewer) {
                $this->broadcastInboxRow($viewer, $session);
            }
        }
    }

    public function broadcastInboxesForMessage(ChatMessage $message): void
    {
        MemberChatInbox::query()
            ->where('session_id', $message->session_id)
            ->where('last_message_id', $message->id)
            ->get()
            ->each(function (MemberChatInbox $row): void {
                $viewer = User::query()->find($row->user_id);
                if (! $viewer) {
                    return;
                }

                $fresh = MemberChatInbox::query()
                    ->where('id', $row->id)
                    ->with(['lastMessage', 'session'])
                    ->first();

                if ($fresh) {
                    $this->realtime->inboxUpdated($fresh, $viewer);
                }
            });
    }

    private function incrementUnreadForRecipients(ChatSession $session, ?int $senderId): void
    {
        foreach ($this->access->participantUserIds($session) as $userId) {
            if ($senderId !== null && $userId === $senderId) {
                continue;
            }

            MemberChatInbox::query()
                ->where('user_id', $userId)
                ->where('session_id', $session->id)
                ->increment('unread_count');
        }
    }

    private function findParticipantRow(User $user, ChatSession $session): MemberChatInbox
    {
        if (! app(\App\Services\Chat\ChatSessionAccessGuard::class)->userCanAccessSession($user, $session)) {
            throw new BusinessRuleException(
                'You are not part of this conversation.',
                ApiErrorCode::ChatNotParticipant,
            );
        }

        $row = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->where('session_id', $session->id)
            ->first();

        if (! $row) {
            throw new BusinessRuleException(
                'This conversation is not in your inbox.',
                ApiErrorCode::ChatNoInboxEntry,
            );
        }

        return $row;
    }

    /**
     * @return list<int>
     */
    private function participantUserIds(ChatSession $session): array
    {
        return $this->access->participantUserIds($session);
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, User>
     */
    private function resolveParticipants(ChatSession $session, array $userIds): array
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        $resolved = [];
        $missingIds = [];

        foreach ($userIds as $userId) {
            $viewer = match (true) {
                $session->member_one_id === $userId => $session->memberOne,
                $session->member_two_id === $userId => $session->memberTwo,
                $session->recipient_id === $userId => null,
                default => null,
            };

            if ($viewer) {
                $resolved[$userId] = $viewer;

                continue;
            }

            $missingIds[] = $userId;
        }

        if ($missingIds !== []) {
            foreach (User::query()->whereIn('id', $missingIds)->get() as $user) {
                $resolved[$user->id] = $user;
            }
        }

        return $resolved;
    }

    private function resolveParticipant(ChatSession $session, int $userId): ?User
    {
        return $this->resolveParticipants($session, [$userId])[$userId] ?? null;
    }

    private function buildPreview(ChatMessage $message): string
    {
        if ($message->content_type === MessageContentType::System) {
            return Str::limit($message->body ?? $message->system_event ?? 'System', 200, '');
        }

        if ($message->content_type === MessageContentType::Media) {
            $label = match ($message->media_kind?->value) {
                'Image' => 'Photo',
                'Voice' => 'Voice',
                'Video' => 'Video',
                'Document' => 'Document',
                default => 'Media',
            };

            return Str::limit($message->body ?? $label, 200, '');
        }

        return Str::limit($message->body ?? '', 200, '');
    }

    private function broadcastInboxRow(User $viewer, ChatSession $session): void
    {
        $row = MemberChatInbox::query()
            ->where('user_id', $viewer->id)
            ->where('session_id', $session->id)
            ->with(['lastMessage', 'session'])
            ->first();

        if ($row) {
            $this->realtime->inboxUpdated($row, $viewer);
        }
    }
}
