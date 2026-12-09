<?php

namespace App\Services\Chat;

use App\Http\Resources\ChatInboxItemResource;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Presence\MemberPresenceResolver;

class ChatInboxListCachePatcher
{
    public function __construct(
        private readonly ChatInboxListCache $cache,
        private readonly MemberPresenceResolver $presenceResolver,
    ) {}

    public function patchForInboxRows(MemberChatInbox ...$rows): void
    {
        foreach ($rows as $row) {
            $viewer = User::query()->find($row->user_id);
            if ($viewer === null) {
                continue;
            }

            $item = $this->buildItem($row, $viewer);

            foreach ([30, 50] as $perPage) {
                if (! $this->cache->patchSessionItem($viewer->id, $perPage, $item)) {
                    $this->cache->invalidateForUser($viewer->id, $perPage);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildItem(MemberChatInbox $row, User $viewer): array
    {
        $row->loadMissing(['lastMessage', 'session']);

        $partner = $row->partner_user_id
            ? User::query()->find($row->partner_user_id)
            : null;

        $presence = $partner !== null
            ? $this->presenceResolver->resolve($partner, $viewer)
            : null;

        return (new ChatInboxItemResource($row))
            ->forViewer($viewer)
            ->withPartner($partner)
            ->withPresence($presence)
            ->resolve();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function sortInboxItems(array $items): array
    {
        usort($items, function (array $left, array $right): int {
            $leftPinned = (bool) ($left['is_pinned'] ?? false);
            $rightPinned = (bool) ($right['is_pinned'] ?? false);

            if ($leftPinned !== $rightPinned) {
                return $rightPinned <=> $leftPinned;
            }

            if ($leftPinned && $rightPinned) {
                $leftPinnedAt = $left['pinned_at'] ?? '';
                $rightPinnedAt = $right['pinned_at'] ?? '';

                return strcmp((string) $rightPinnedAt, (string) $leftPinnedAt);
            }

            $leftAt = $left['last_message_at'] ?? '';
            $rightAt = $right['last_message_at'] ?? '';

            return strcmp((string) $rightAt, (string) $leftAt);
        });

        return array_values($items);
    }
}
