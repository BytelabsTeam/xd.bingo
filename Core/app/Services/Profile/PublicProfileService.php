<?php

namespace App\Services\Profile;

use App\Enums\PublicProfileContext;
use App\Http\Resources\PublicProfileResource;
use App\Models\User;
use App\Services\Chat\MemberHasChatResolver;
use App\Services\Chat\ViewerDirectChatSessionResolver;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Presence\MemberPresenceResolver;
use App\Support\DeletedAccountLabel;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PublicProfileService
{
    public function __construct(
        private readonly ProfileResponseCache $profileCache,
        private readonly MemberHasChatResolver $hasChatResolver,
        private readonly ViewerDirectChatSessionResolver $viewerChatSessions,
        private readonly MemberPresenceResolver $presenceResolver,
        private readonly ViewerLikeStatusResolver $likeStatus,
    ) {}

    public function get(User $viewer, User $target, PublicProfileContext $context): PublicProfileResource|array
    {
        if (DeletedAccountLabel::isDeleted($target)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        if ((int) $viewer->id === (int) $target->id) {
            $cached = $this->profileCache->getOwn((int) $target->id);
            if ($cached !== null) {
                return $this->enrichViewerFields($cached, $viewer, $target);
            }
        } else {
            $cached = $this->profileCache->getPublic((int) $viewer->id, (int) $target->id);
            if ($cached !== null) {
                return $this->enrichViewerFields($cached, $viewer, $target);
            }
        }

        $target->load(['province', 'city', 'profilePhotos', 'ownTags', 'moreInfo']);
        $viewerChatSessionId = (int) $viewer->id === (int) $target->id
            ? null
            : $this->viewerChatSessions->sessionIdWith($viewer, (int) $target->id);
        $liked = (int) $viewer->id === (int) $target->id
            ? false
            : $this->likeStatus->hasLiked($viewer, $target);
        $resource = new PublicProfileResource($target, $context, null, null, $viewerChatSessionId, $liked);
        $payload = $resource->resolve();

        if ((int) $viewer->id === (int) $target->id) {
            $this->profileCache->putOwn((int) $target->id, $payload);
        } else {
            $this->profileCache->putPublic((int) $viewer->id, (int) $target->id, $payload);
        }

        return $resource;
    }

    public function getPayload(User $viewer, User $target, PublicProfileContext $context): array
    {
        $result = $this->get($viewer, $target, $context);

        return $result instanceof PublicProfileResource ? $result->resolve() : $result;
    }

    public function forgetForUser(int $userId): void
    {
        $this->profileCache->forgetPublicForTarget($userId);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichViewerFields(array $payload, User $viewer, User $target): array
    {
        $userId = (int) $target->id;
        $flags = $this->hasChatResolver->forUserIds([$userId]);
        $payload['has_chat'] = $flags[$userId] ?? false;
        $payload['chat_session_id'] = (int) $viewer->id === $userId
            ? null
            : $this->viewerChatSessions->sessionIdWith($viewer, $userId);
        $payload['presence'] = $this->presenceResolver->resolve($target, $viewer);
        $payload['liked'] = (int) $viewer->id === $userId
            ? false
            : $this->likeStatus->hasLiked($viewer, $target);

        return $payload;
    }
}
