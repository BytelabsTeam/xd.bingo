<?php

namespace App\Services\Notification;

use App\Enums\MemberEventType;
use App\Http\Resources\MemberNotificationResource;
use App\Models\MemberNotification;
use App\Models\User;
use App\Support\MemberPreferencesNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberNotificationService
{
    public function emit(MemberEventType $type, User $user, array $payload = []): MemberNotification
    {
        return MemberNotification::query()->create([
            'user_id' => $user->id,
            'event_type' => $type,
            'payload' => $payload,
            'created_at' => now(),
        ]);
    }

    public function list(User $user, int $perPage = 20): AnonymousResourceCollection
    {
        $paginator = MemberNotification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return MemberNotificationResource::collection($paginator);
    }

    public function markRead(User $user, MemberNotification $notification): MemberNotificationResource
    {
        if ($notification->user_id !== $user->id) {
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return new MemberNotificationResource($notification);
    }

    /** @return array<string, mixed> */
    public function getPreferences(User $user): array
    {
        return array_merge(
            $this->defaultPreferences(),
            MemberPreferencesNormalizer::normalize($user->member_preferences),
        );
    }

    /** @return array<string, mixed> */
    public function defaultPreferences(): array
    {
        return [
            'delivery_mode' => 'ActivePlatformOnly',
            'events' => [
                MemberEventType::MatchFound->value => true,
                MemberEventType::ChatMessageReceived->value => true,
                MemberEventType::ChatEnded->value => true,
                MemberEventType::ChatRequestReceived->value => true,
                MemberEventType::ChatRequestUpdated->value => true,
                MemberEventType::LikedYou->value => true,
                MemberEventType::LikesMatched->value => true,
                MemberEventType::ProfileViewed->value => true,
                MemberEventType::AnonymousMessageReceived->value => true,
                MemberEventType::DiscoveryListRefreshed->value => true,
                MemberEventType::ProfileRevealed->value => true,
                MemberEventType::ReferralQualified->value => true,
                MemberEventType::ReferralMilestoneReached->value => true,
                MemberEventType::AiMatchDailyReady->value => true,
                MemberEventType::OnboardingIncompleteReminder->value => true,
                MemberEventType::SupportUserMessageReceived->value => true,
                MemberEventType::SupportAgentActivity->value => true,
                MemberEventType::PaymentInitiated->value => true,
                MemberEventType::PaymentCompleted->value => true,
            ],
        ];
    }
}
