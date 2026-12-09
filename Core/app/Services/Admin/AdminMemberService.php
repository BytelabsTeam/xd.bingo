<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\Admin\AdminMemberOverviewResource;
use App\Http\Resources\Admin\AdminMemberReviewResource;
use App\Http\Resources\AdminMemberDetailResource;
use App\Http\Resources\AdminMemberSummaryResource;
use App\Http\Resources\AdminReportResource;
use App\Models\AiOnboardingSession;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Models\UserReport;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\AiOnboardingService;
use App\Services\Matching\RandomMatchService;
use App\Services\Profile\ProfilePhotoService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminMemberService
{
    public function __construct(
        private readonly RandomMatchService $randomMatch,
        private readonly MemberAccountDeletionService $accountDeletion,
        private readonly AiOnboardingService $onboarding,
        private readonly AdminMemberInsightsService $insights,
        private readonly ProfilePhotoService $profilePhotos,
    ) {}

    /** @return AnonymousResourceCollection<int, AdminMemberSummaryResource> */
    public function search(array $filters, int $perPage = 20): AnonymousResourceCollection
    {
        $query = User::query()->where('is_admin', false);

        if (! empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }

        if (! empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function ($builder) use ($q): void {
                $builder->where('display_name', 'like', "%{$q}%")
                    ->orWhere('referral_code', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            });
        }

        if (! empty($filters['platform']) && ! empty($filters['external_user_id'])) {
            $query->whereHas('platforms', function ($q) use ($filters): void {
                $q->where('platform', $filters['platform'])
                    ->where('external_user_id', $filters['external_user_id']);
            });
        } elseif (! empty($filters['platform'])) {
            $query->whereHas('platforms', fn ($q) => $q->where('platform', $filters['platform']));
        }

        $paginator = $query
            ->with([
                'platforms',
                'subscriptions' => function ($q): void {
                    $q->with('plan')
                        ->where('status', SubscriptionStatus::Active)
                        ->where('starts_at', '<=', now())
                        ->where(function ($inner): void {
                            $inner->whereNull('ends_at')->orWhere('ends_at', '>', now());
                        })
                        ->orderByDesc('starts_at')
                        ->orderByDesc('id');
                },
            ])
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminMemberSummaryResource::collection($paginator);
    }

    /** @return AnonymousResourceCollection<int, AdminMemberReviewResource> */
    public function review(int $perPage = 20): AnonymousResourceCollection
    {
        $paginator = User::query()
            ->where('is_admin', false)
            ->with(['city', 'profilePhotos'])
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminMemberReviewResource::collection($paginator);
    }

    public function hideFromDiscovery(User $member): AdminMemberReviewResource
    {
        $member->update(['profile_hidden' => true]);

        $member->load(['city', 'profilePhotos']);

        return new AdminMemberReviewResource($member->fresh(['city', 'profilePhotos']));
    }

    public function softDeletePhoto(User $member, UserProfilePhoto $photo): AdminMemberReviewResource
    {
        $this->profilePhotos->delete($member, $photo);

        return new AdminMemberReviewResource($member->fresh(['city', 'profilePhotos']));
    }

    public function detail(User $member): AdminMemberDetailResource
    {
        $member->load([
            'platforms',
            'province',
            'city',
            'geo',
            'referrer',
            'deletedBy',
        ]);

        $activeSession = ChatSession::query()
            ->where('status', ChatSessionStatus::Active)
            ->where(fn ($q) => $q->where('member_one_id', $member->id)->orWhere('member_two_id', $member->id))
            ->with(['memberOne', 'memberTwo'])
            ->first();

        return new AdminMemberDetailResource([
            'member' => $member,
            'active_session' => $activeSession,
            'include_onboarding' => false,
        ]);
    }

    public function overview(User $member): AdminMemberOverviewResource
    {
        $member->load([
            'platforms',
            'province',
            'city',
            'geo',
            'referrer',
            'profilePhotos',
            'tags',
            'ownTags',
            'moreInfo',
            'aiOnboardingSessions',
            'deletedBy',
        ]);

        $funnelPayload = $this->insights->funnelFor($member);
        $engagement = $this->insights->engagementFor($member);
        $planSnapshot = app(\App\Services\Plan\PlanGateService::class)->snapshot($member);

        return new AdminMemberOverviewResource([
            'member' => $member,
            'funnel' => $funnelPayload['funnel'],
            'funnel_states' => $funnelPayload['funnel_states'],
            'engagement' => [
                'total_sessions' => $engagement['total_sessions'],
                'active_sessions' => $engagement['active_sessions'],
                'messages_sent' => $engagement['messages_sent'],
                'messages_received' => $engagement['messages_received'],
            ],
            'subscription' => $planSnapshot['subscription'],
        ]);
    }

    public function repairCollectableTags(User $member, string $locale = 'fa'): AdminMemberOverviewResource
    {
        $member->load(['tags', 'ownTags', 'province', 'city']);

        $coverage = app(AiOnboardingRequirementsService::class)->computeTagCoverage($member);

        if ($coverage['is_complete']) {
            throw new BusinessRuleException(
                'Tag coverage is already complete.',
                ApiErrorCode::AdminMemberRepairNotNeeded,
            );
        }

        $session = AiOnboardingSession::query()
            ->where('user_id', $member->id)
            ->whereNotNull('messages')
            ->latest('id')
            ->first();

        if ($session === null || ($session->messages ?? []) === []) {
            throw new BusinessRuleException(
                'No onboarding transcript is available to repair tags from.',
                ApiErrorCode::AdminMemberRepairNoTranscript,
            );
        }

        try {
            $this->onboarding->repairCollectableTagsFromLatestSession($member, $locale);
        } catch (Throwable $e) {
            Log::error('admin.member.repair_collectable_tags.failed', [
                'user_id' => $member->id,
                'error' => $e->getMessage(),
            ]);

            throw new BusinessRuleException(
                'AI provider failed while repairing missing tags.',
                ApiErrorCode::AdminAiUnavailable,
            );
        }

        return $this->overview($member->fresh());
    }

    public function suspend(User $member, ?string $reason = null): AdminMemberDetailResource
    {
        $member->update([
            'account_status' => AccountStatus::Suspended,
        ]);

        $this->tearDownMemberActivity($member);

        return $this->detail($member->fresh());
    }

    public function ban(User $member, ?string $reason = null): AdminMemberDetailResource
    {
        $member->update([
            'account_status' => AccountStatus::Banned,
        ]);

        $this->tearDownMemberActivity($member);

        return $this->detail($member->fresh());
    }

    public function restore(User $member): AdminMemberDetailResource
    {
        $member->update([
            'account_status' => AccountStatus::Active,
        ]);

        return $this->detail($member->fresh());
    }

    public function delete(User $member, string $reason, User $admin): AdminMemberDetailResource
    {
        $deleted = $this->accountDeletion->delete($member, $reason, $admin);

        return $this->detail($deleted);
    }

    public function restartOnboardingTags(User $member, string $locale = 'fa'): AdminMemberDetailResource
    {
        $this->onboarding->restartForAdmin($member, $locale);

        return $this->detail($member->fresh());
    }

    public function allowOnboardingTagRestart(User $member): AdminMemberDetailResource
    {
        $this->onboarding->allowTagRestart($member);

        return $this->detail($member->fresh());
    }

    /**
     * @param  array{status?: ?ReportStatus, source?: ?ReportSource, q?: ?string, sort?: string}  $filters
     * @return AnonymousResourceCollection<int, AdminReportResource>
     */
    public function listReports(array $filters = [], int $perPage = 20): AnonymousResourceCollection
    {
        $query = UserReport::query()
            ->with(['reporter', 'reportedUser']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['source'])) {
            $query->where('source', $filters['source']->value);
        }

        if (! empty($filters['q'])) {
            $q = trim((string) $filters['q']);
            $query->where(function ($builder) use ($q): void {
                if (ctype_digit($q)) {
                    $id = (int) $q;
                    $builder->where('id', $id)
                        ->orWhere('reporter_id', $id)
                        ->orWhere('reported_user_id', $id);
                }

                $builder->orWhereHas('reporter', fn ($user) => $user->where('display_name', 'like', "%{$q}%"))
                    ->orWhereHas('reportedUser', fn ($user) => $user->where('display_name', 'like', "%{$q}%"));
            });
        }

        if (($filters['sort'] ?? 'newest') === 'oldest') {
            $query->orderBy('created_at');
        } else {
            $query->orderByDesc('created_at');
        }

        return AdminReportResource::collection($query->paginate($perPage));
    }

    public function updateReport(UserReport $report, ReportStatus $status): AdminReportResource
    {
        $report->update(['status' => $status]);

        return new AdminReportResource($report->fresh(['reporter', 'reportedUser']));
    }

    private function tearDownMemberActivity(User $member): void
    {
        $this->randomMatch->leaveQueue($member);
    }
}
