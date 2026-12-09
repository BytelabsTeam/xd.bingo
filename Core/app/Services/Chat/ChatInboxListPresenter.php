<?php

namespace App\Services\Chat;

use App\Http\Resources\ChatInboxItemResource;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Presence\MemberPresenceResolver;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ChatInboxListPresenter
{
    public function __construct(
        private readonly MemberPresenceResolver $presenceResolver,
    ) {}

    /**
     * @param  LengthAwarePaginator<MemberChatInbox>  $paginator
     */
    public function present(LengthAwarePaginator $paginator, User $viewer): AnonymousResourceCollection
    {
        /** @var Collection<int, MemberChatInbox> $rows */
        $rows = collect($paginator->items());

        $partnerIds = $rows
            ->pluck('partner_user_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        /** @var Collection<int, User> $partners */
        $partners = $partnerIds === []
            ? collect()
            : User::query()->whereIn('id', $partnerIds)->get()->keyBy('id');

        $presences = $this->presenceResolver->resolveMany($partners->values(), $viewer);

        return ChatInboxItemResource::collection(
            $paginator->through(
                function (MemberChatInbox $row) use ($viewer, $partners, $presences): ChatInboxItemResource {
                    $partner = $row->partner_user_id ? $partners->get($row->partner_user_id) : null;

                    return (new ChatInboxItemResource($row))
                        ->forViewer($viewer)
                        ->withPartner($partner)
                        ->withPresence(
                            $partner !== null ? ($presences[$partner->id] ?? null) : null,
                        );
                },
            ),
        );
    }
}
