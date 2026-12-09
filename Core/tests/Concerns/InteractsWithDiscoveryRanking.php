<?php

namespace Tests\Concerns;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Models\ChatSession;
use App\Models\MemberLike;
use App\Models\User;
use App\Services\Discovery\DiscoveryService;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

trait InteractsWithDiscoveryRanking
{
    /** @param  array<string, mixed>  $attributes */
    protected function makeDiscoveryViewer(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Male,
            'is_admin' => false,
            'profile_hidden' => false,
        ], $attributes));
    }

    /** @param  array<string, mixed>  $attributes */
    protected function makeDiscoveryCandidate(array $attributes = [], bool $withGalleryPhoto = true): User
    {
        $candidate = User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => Gender::Female,
            'is_admin' => false,
            'profile_hidden' => false,
            // Healthy by default so global likes/offline demotion does not skew ranking tests.
            'last_active_at' => now(),
        ], $attributes));

        if ($withGalleryPhoto) {
            $this->giveDiscoveryGalleryPhoto($candidate);
        }

        return $candidate;
    }

    protected function giveDiscoveryGalleryPhoto(User $user, ?string $storagePath = null): void
    {
        $user->profilePhotos()->create([
            'storage_path' => $storagePath ?? 'profile-photos/discovery-'.$user->id.'.jpg',
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);
        if (! $user->has_face_in_profile) {
            $user->update(['has_face_in_profile' => true]);
        }
    }

    protected function giveReceivedLikes(User $candidate, int $count, ?Carbon $createdAt = null): void
    {
        $createdAt ??= now();

        for ($i = 0; $i < $count; $i++) {
            $liker = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => Gender::Male,
            ]);

            MemberLike::query()->create([
                'liker_id' => $liker->id,
                'liked_id' => $candidate->id,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }

    /** @return list<int> */
    protected function discoveryListIds(User $viewer, int $page = 1): array
    {
        $payload = app(DiscoveryService::class)->getListPage($viewer, $page);

        return array_column(json_decode(response()->json($payload)->getContent(), true)['items'], 'id');
    }

    /** @return list<int> */
    protected function discoveryListIdsViaApi(User $viewer, int $page = 1): array
    {
        Sanctum::actingAs($viewer);

        return collect($this->getJson("/api/discovery/list?page={$page}")->assertOk()->json('items'))
            ->pluck('id')
            ->all();
    }

    protected function linkChatSession(User $viewer, User $partner, ChatProductLine $productLine = ChatProductLine::DirectChat): ChatSession
    {
        return ChatSession::query()->create([
            'product_line' => $productLine,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $viewer->id,
            'member_two_id' => $partner->id,
            'initiator_id' => $viewer->id,
            'recipient_id' => $partner->id,
            'started_at' => now(),
        ]);
    }

    protected function pendingDirectRequestBetween(User $initiator, User $recipient): ChatSession
    {
        return ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectRequest,
            'status' => ChatSessionStatus::Ended,
            'initiator_id' => $initiator->id,
            'recipient_id' => $recipient->id,
            'member_one_id' => $recipient->id,
            'member_two_id' => $initiator->id,
            'request_status' => ChatRequestStatus::Pending,
            'request_expires_at' => now()->addHours(48),
        ]);
    }

    protected function giveReceivedDirectRequests(User $candidate, int $count, ChatRequestStatus $status = ChatRequestStatus::Pending): void
    {
        for ($i = 0; $i < $count; $i++) {
            $sender = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => Gender::Male,
            ]);

            ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectRequest,
                'status' => ChatSessionStatus::Ended,
                'initiator_id' => $sender->id,
                'recipient_id' => $candidate->id,
                'member_one_id' => $candidate->id,
                'member_two_id' => $sender->id,
                'request_status' => $status,
                'request_expires_at' => now()->addHours(48),
            ]);
        }
    }
}
