<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AiMatchListEntry;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\MemberNotification;
use App\Models\MemberProfileView;
use App\Models\PhoneVerification;
use App\Models\PushSubscription;
use App\Models\RandomMatchQueueEntry;
use App\Models\TruthOrDareQueueEntry;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\AiMatch\AiMatchListCache;
use App\Services\AiMatch\AiMatchPeriod;
use App\Services\Chat\ChatInboxListCache;
use App\Services\Chat\ChatMessageListCache;
use App\Services\Chat\ChatSessionContextCache;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\DirectRequest\DirectRequestIncomingCache;
use App\Services\Discovery\DiscoveryListCache;
use App\Services\Games\TruthOrDare\TruthOrDareMatchService;
use App\Services\Likes\LikesReceivedListCache;
use App\Services\Matching\RandomMatchService;
use App\Services\ProfileViews\ProfileViewsReceivedListCache;
use App\Services\ReadModels\RedisReadModelStore;
use App\Services\Safety\GlobalBlockCache;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MemberAccountDeletionService
{
    public function __construct(
        private readonly RandomMatchService $randomMatch,
        private readonly TruthOrDareMatchService $truthOrDareMatch,
        private readonly RedisReadModelStore $readModels,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatSessionContextCache $sessionContextCache,
        private readonly AiMatchListCache $aiMatchListCache,
        private readonly AiMatchPeriod $aiMatchPeriod,
        private readonly DiscoveryListCache $discoveryListCache,
        private readonly NeverChattedMembersStore $neverChatted,
        private readonly GlobalBlockCache $blockCache,
        private readonly LikesReceivedListCache $likesReceivedListCache,
        private readonly ProfileViewsReceivedListCache $profileViewsReceivedListCache,
        private readonly DirectRequestIncomingCache $directRequestIncomingCache,
    ) {}

    public function delete(User $member, string $reason, User $deletedBy): User
    {
        if ($member->is_admin) {
            throw new BusinessRuleException('Admin accounts cannot be deleted.');
        }

        if ($member->isDeleted()) {
            throw new BusinessRuleException(
                'This account has already been deleted.',
                ApiErrorCode::AccountDeleted,
            );
        }

        $partnerUserIds = [];
        $affectedSessionIds = [];
        $likesViewsAffectedIds = [];
        $chatRequestCacheUserIds = [];

        $deletedUser = DB::transaction(function () use (
            $member,
            $reason,
            $deletedBy,
            &$partnerUserIds,
            &$affectedSessionIds,
            &$likesViewsAffectedIds,
            &$chatRequestCacheUserIds,
        ): User {
            $userId = $member->id;
            $phone = $member->phone;

            $this->randomMatch->leaveQueue($member);
            $this->truthOrDareMatch->leaveQueue($member);

            $member->tokens()->delete();

            $sessions = ChatSession::query()
                ->where(fn ($q) => $q->where('member_one_id', $userId)->orWhere('member_two_id', $userId))
                ->get();

            foreach ($sessions as $session) {
                $affectedSessionIds[] = $session->id;

                if ($session->status === ChatSessionStatus::Active) {
                    $session->update([
                        'status' => ChatSessionStatus::Ended,
                        'ended_at' => now(),
                    ]);
                }

                $partner = $session->partnerOf($member);
                if ($partner) {
                    $partnerUserIds[] = $partner->id;
                }
            }

            $partnerUserIds = array_values(array_unique($partnerUserIds));
            $deletedLabel = DeletedAccountLabel::displayName();

            MemberChatInbox::query()
                ->where('partner_user_id', $userId)
                ->update([
                    'partner_display_name' => $deletedLabel,
                ]);

            MemberChatInbox::query()->where('user_id', $userId)->delete();

            $this->deleteProfilePhotos($member);
            $member->platforms()->delete();
            $member->tags()->detach();
            $member->aiOnboardingSessions()->delete();
            PushSubscription::query()->where('user_id', $userId)->delete();
            MemberNotification::query()->where('user_id', $userId)->delete();

            RandomMatchQueueEntry::query()->where('user_id', $userId)->each(function (RandomMatchQueueEntry $entry): void {
                $entry->appliedFilters()->delete();
                $entry->delete();
            });

            AiMatchListEntry::query()
                ->where('viewer_id', $userId)
                ->orWhere('candidate_id', $userId)
                ->delete();

            $blocks = MemberBlock::query()
                ->where('blocker_id', $userId)
                ->orWhere('blocked_user_id', $userId)
                ->get();

            foreach ($blocks as $block) {
                if ($block->blocker_id && $block->blocked_user_id) {
                    $this->blockCache->forget($block->blocker_id, $block->blocked_user_id);
                }
            }

            MemberBlock::query()
                ->where('blocker_id', $userId)
                ->orWhere('blocked_user_id', $userId)
                ->delete();

            MemberMatchHistory::query()
                ->where('user_a_id', $userId)
                ->orWhere('user_b_id', $userId)
                ->delete();

            $likeCounterparties = MemberLike::query()
                ->where('liker_id', $userId)
                ->orWhere('liked_id', $userId)
                ->get(['liker_id', 'liked_id']);

            foreach ($likeCounterparties as $like) {
                $likesViewsAffectedIds[] = (int) $like->liker_id;
                $likesViewsAffectedIds[] = (int) $like->liked_id;
            }

            MemberLike::query()
                ->where('liker_id', $userId)
                ->orWhere('liked_id', $userId)
                ->delete();

            $viewCounterparties = MemberProfileView::query()
                ->where('viewer_id', $userId)
                ->orWhere('viewed_id', $userId)
                ->get(['viewer_id', 'viewed_id']);

            foreach ($viewCounterparties as $view) {
                $likesViewsAffectedIds[] = (int) $view->viewer_id;
                $likesViewsAffectedIds[] = (int) $view->viewed_id;
            }

            MemberProfileView::query()
                ->where('viewer_id', $userId)
                ->orWhere('viewed_id', $userId)
                ->delete();

            $pendingRequests = ChatSession::query()
                ->directRequests()
                ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Waiting])
                ->where(fn ($q) => $q->where('initiator_id', $userId)->orWhere('recipient_id', $userId))
                ->get(['id', 'initiator_id', 'recipient_id']);

            foreach ($pendingRequests as $request) {
                if ($request->initiator_id !== null) {
                    $chatRequestCacheUserIds[] = (int) $request->initiator_id;
                }
                if ($request->recipient_id !== null) {
                    $chatRequestCacheUserIds[] = (int) $request->recipient_id;
                }
            }

            if ($pendingRequests->isNotEmpty()) {
                ChatSession::query()
                    ->whereIn('id', $pendingRequests->pluck('id'))
                    ->update(['request_status' => ChatRequestStatus::Cancelled]);
            }

            TruthOrDareQueueEntry::query()->where('user_id', $userId)->delete();

            if ($phone) {
                PhoneVerification::query()->where('phone', $phone)->delete();
            }

            $member->update([
                'display_name' => $deletedLabel,
                'phone' => null,
                'email' => null,
                'password' => null,
                'gender' => null,
                'looking_for' => null,
                'birth_date' => null,
                'province_id' => null,
                'city_id' => null,
                'bio' => null,
                'avatar_path' => null,
                'verification_status' => \App\Enums\VerificationStatus::Unverified,
                'verification_birth_date' => null,
                'verification_rejected_at' => null,
                'national_id_hash' => null,
                'active_platform' => null,
                'active_platform_at' => null,
                'referral_code' => 'DEL'.str_pad((string) $userId, 8, '0', STR_PAD_LEFT),
                'referred_by_id' => null,
                'referral_status' => null,
                'referral_qualified_at' => null,
                'referral_rewarded_at' => null,
                'anonymous_link_slug' => null,
                'member_preferences' => null,
                'profile_hidden' => false,
                'break_enabled' => false,
                'boost_expires_at' => null,
                'onboarding_completed' => false,
                'profile_completed' => false,
                'profile_completion_version' => null,
                'last_active_at' => null,
                'is_beta' => false,
                'is_support' => false,
                'account_status' => AccountStatus::Deleted,
                'deleted_at' => now(),
                'deletion_reason' => $reason,
                'deleted_by_id' => $deletedBy->id,
            ]);

            return $member->fresh();
        });

        $likesViewsAffectedIds = array_values(array_unique(array_filter(
            $likesViewsAffectedIds,
            fn (int $id): bool => $id !== $deletedUser->id,
        )));
        $chatRequestCacheUserIds = array_values(array_unique(array_filter(
            $chatRequestCacheUserIds,
            fn (int $id): bool => $id !== $deletedUser->id,
        )));

        $this->purgeRedis(
            $deletedUser->id,
            $partnerUserIds,
            $affectedSessionIds,
            $likesViewsAffectedIds,
            $chatRequestCacheUserIds,
        );

        return $deletedUser;
    }

    private function deleteProfilePhotos(User $member): void
    {
        $member->profilePhotos()->each(function (UserProfilePhoto $photo): void {
            Storage::disk('public')->delete($photo->storage_path);
            $photo->delete();
        });
    }

    /**
     * @param  list<int>  $partnerUserIds
     * @param  list<int>  $sessionIds
     * @param  list<int>  $likesViewsAffectedIds
     * @param  list<int>  $chatRequestCacheUserIds
     */
    private function purgeRedis(
        int $userId,
        array $partnerUserIds,
        array $sessionIds,
        array $likesViewsAffectedIds = [],
        array $chatRequestCacheUserIds = [],
    ): void {
        $this->readModels->forgetRecentSessionId($userId);
        $this->inboxListCache->invalidateForUser($userId);
        $this->inboxListCache->invalidateForUsers(...$partnerUserIds);

        foreach (array_unique($sessionIds) as $sessionId) {
            $this->sessionContextCache->forget($sessionId);
            $this->messageListCache->invalidateForSessionParticipants($sessionId, $userId, ...$partnerUserIds);
        }

        $aiPeriodKey = $this->aiMatchPeriod->periodKey();
        $this->aiMatchListCache->forgetList($userId, $aiPeriodKey);
        $this->aiMatchListCache->clearGeneratingLock($userId, $aiPeriodKey);

        $this->discoveryListCache->invalidateForViewer($userId);

        $this->likesReceivedListCache->forget($userId);
        foreach ($likesViewsAffectedIds as $affectedId) {
            $this->likesReceivedListCache->forget($affectedId);
            $this->profileViewsReceivedListCache->forget($affectedId);
        }
        $this->profileViewsReceivedListCache->forget($userId);

        $this->directRequestIncomingCache->forget($userId);
        foreach ($chatRequestCacheUserIds as $affectedId) {
            $this->directRequestIncomingCache->forget($affectedId);
        }

        $this->neverChatted->forget($userId);

        Cache::forget("admin:member_insights:{$userId}");
    }
}
