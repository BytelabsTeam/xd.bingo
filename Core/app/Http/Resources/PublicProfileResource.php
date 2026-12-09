<?php

namespace App\Http\Resources;

use App\Enums\PublicProfileContext;
use App\Models\AiMatchListEntry;
use App\Models\MemberLike;
use App\Models\MemberProfileView;
use App\Models\User;
use App\Services\Chat\MemberHasChatResolver;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Presence\MemberPresenceResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class PublicProfileResource extends JsonResource
{
    public function __construct(
        $resource,
        private readonly PublicProfileContext $context,
        private readonly ?AiMatchListEntry $aiMatchEntry = null,
        private readonly ?MemberLike $memberLike = null,
        private readonly ?int $viewerChatSessionId = null,
        private readonly ?bool $liked = null,
        private readonly ?MemberProfileView $memberProfileView = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $showBio = in_array($this->context, [
            PublicProfileContext::Discovery,
            PublicProfileContext::OnboardingMatchPreview,
            PublicProfileContext::AiMatchList,
            PublicProfileContext::AiMatchUnlocked,
            PublicProfileContext::LikeReceived,
            PublicProfileContext::LikeUnlocked,
            PublicProfileContext::ProfileViewReceived,
            PublicProfileContext::ProfileViewUnlocked,
        ], true);

        // AI Match / Like / ProfileView locked candidates still include photo URLs; clients blur when
        // unlocked flags are false.
        $showPhotos = ($this->context !== PublicProfileContext::AiMatchList
                || $this->aiMatchEntry !== null)
            && ($this->context !== PublicProfileContext::LikeReceived || $this->memberLike !== null)
            && ($this->context !== PublicProfileContext::ProfileViewReceived || $this->memberProfileView !== null);

        $data = [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'gender' => $this->gender?->value,
            'looking_for' => $this->looking_for?->value,
            'age' => $this->age(),
            'height' => $this->height,
            'more_info' => UserMoreInfoResource::fromUser($this->resource),
            'province' => $this->province?->name,
            'city' => $this->city?->name,
            'bio' => $showBio ? $this->bio : null,
            'self_text' => $showBio ? $this->self_text : null,
            'desired_text' => $showBio ? $this->desired_text : null,
            'avatar_url' => $showPhotos && $this->avatar_path ? asset('storage/'.$this->avatar_path) : null,
            'photos' => $showPhotos
                ? UserProfilePhotoResource::collection(
                    $this->whenLoaded('profilePhotos', fn () => $this->profilePhotos, collect()),
                )
                : [],
            'own_tags' => $this->when(
                $this->relationLoaded('ownTags'),
                fn () => OwnTagPublicResource::collection($this->ownTags),
            ),
            'verification_status' => $this->verification_status->value,
            'context' => $this->context->value,
            'has_chat' => $this->resolveHasChat(),
            'chat_session_id' => $this->viewerChatSessionId,
            'presence' => $this->resolvePresence($request),
            'liked' => $this->resolveLiked($request),
        ];

        if ($this->aiMatchEntry !== null) {
            $data['ai_match'] = [
                'rank' => $this->aiMatchEntry->rank,
                'match_score' => $this->aiMatchEntry->match_score,
                'photo_visible' => $this->aiMatchEntry->photo_visible,
                'unlocked' => $this->aiMatchEntry->isUnlocked(),
                'active_chat_backfill' => $this->aiMatchEntry->active_chat_backfill,
            ];
        }

        if ($this->memberLike !== null) {
            $data['like'] = [
                'like_id' => $this->memberLike->id,
                'unlocked' => $this->memberLike->isUnlocked(),
                'matched' => $this->memberLike->isMatched(),
                'created_at' => $this->memberLike->created_at?->toIso8601String(),
            ];
        }

        if ($this->memberProfileView !== null) {
            $data['profile_view'] = [
                'profile_view_id' => $this->memberProfileView->id,
                'unlocked' => $this->memberProfileView->isUnlocked(),
                'created_at' => $this->memberProfileView->created_at?->toIso8601String(),
                'last_viewed_at' => $this->memberProfileView->last_viewed_at?->toIso8601String(),
            ];
        }

        return $data;
    }

    private function resolveHasChat(): bool
    {
        $userId = (int) $this->id;
        $flags = app(MemberHasChatResolver::class)->forUserIds([$userId]);

        return $flags[$userId] ?? false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolvePresence(Request $request): ?array
    {
        $viewer = $request->user();

        if (! $viewer instanceof User) {
            return null;
        }

        return app(MemberPresenceResolver::class)->resolve($this->resource, $viewer);
    }

    private function resolveLiked(Request $request): bool
    {
        if ($this->liked !== null) {
            return $this->liked;
        }

        $viewer = $request->user();
        if (! $viewer instanceof User || (int) $viewer->id === (int) $this->id) {
            return false;
        }

        return app(ViewerLikeStatusResolver::class)->hasLiked($viewer, $this->resource);
    }
}
