<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\Platform;
use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminMemberActionRequest;
use App\Http\Requests\Api\Admin\AdminMemberDeleteRequest;
use App\Http\Requests\Api\Admin\AdminMemberSendMessageRequest;
use App\Http\Requests\Api\Admin\AdminUpdateMemberDisplayNameRequest;
use App\Http\Requests\Api\Admin\AdminUpdateReportRequest;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Models\UserReport;
use App\Services\Admin\AdminDisplayNameScanService;
use App\Services\Admin\AdminMemberInsightsService;
use App\Services\Admin\AdminMemberService;
use App\Services\Admin\AdminMemberUserAnalyticsService;
use App\Services\Admin\AdminMessageDeliveryService;
use App\Support\LocaleResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminMemberController extends Controller
{
    public function __construct(
        private readonly AdminMemberService $members,
        private readonly AdminMemberInsightsService $insights,
        private readonly AdminMemberUserAnalyticsService $userAnalytics,
        private readonly AdminMessageDeliveryService $adminMessages,
        private readonly AdminDisplayNameScanService $displayNameScan,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'id' => ['nullable', 'integer'],
            'platform' => ['nullable', Rule::enum(Platform::class)],
            'external_user_id' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->members->search(
            $request->only(['q', 'id', 'platform', 'external_user_id']),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function review(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return $this->members->review(
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function scanDisplayNames(): JsonResponse
    {
        return response()->json($this->displayNameScan->scan());
    }

    public function updateDisplayName(AdminUpdateMemberDisplayNameRequest $request, User $user): JsonResponse
    {
        $updated = $this->displayNameScan->updateDisplayName(
            $user,
            (string) $request->validated('display_name'),
        );

        return response()->json([
            'id' => (int) $updated->id,
            'display_name' => $updated->display_name,
        ]);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json($this->members->detail($user));
    }

    public function overview(User $user): JsonResponse
    {
        return response()->json($this->members->overview($user));
    }

    public function repairCollectableTags(User $user, Request $request): JsonResponse
    {
        return response()->json(
            $this->members->repairCollectableTags($user, LocaleResolver::fromRequest($request)),
        );
    }

    public function analytics(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'range' => ['nullable', Rule::in(['7d', '30d', '90d', 'all'])],
        ]);

        return response()->json(
            $this->userAnalytics->analytics($user, (string) $request->query('range', '30d')),
        );
    }

    public function insights(User $user): JsonResponse
    {
        return response()->json($this->insights->insights($user));
    }

    public function insightsSection(User $user, string $section): JsonResponse
    {
        if (! in_array($section, ['engagement', 'economy', 'referrals', 'matching', 'trust'], true)) {
            abort(404);
        }

        return response()->json($this->insights->section($user, $section));
    }

    public function likes(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'side' => ['required', Rule::in(['sent', 'received', 'matched'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->insights->listLikes(
            $user,
            $request->query('side'),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function profileViews(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'side' => ['required', Rule::in(['sent', 'received'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->insights->listProfileViews(
            $user,
            $request->query('side'),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function sessionMessages(User $user, \App\Models\ChatSession $session, Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'before_id' => ['nullable', 'integer', 'min:1'],
            'after_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->insights->listSessionMessages(
            $user,
            $session,
            (int) $request->query('per_page', 50),
            $request->query('before_id') !== null ? (int) $request->query('before_id') : null,
            $request->query('after_id') !== null ? (int) $request->query('after_id') : null,
        )->response();
    }

    public function sessions(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->insights->listSessions($user, (int) $request->query('per_page', 20))->response();
    }

    public function transactions(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->insights->listTransactions($user, (int) $request->query('per_page', 20))->response();
    }

    public function memberReports(User $user, Request $request): JsonResponse
    {
        $request->validate([
            'side' => ['required', Rule::in(['filed', 'received'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return $this->insights->listReports(
            $user,
            $request->query('side'),
            (int) $request->query('per_page', 20),
        )->response();
    }

    public function suspend(User $user, AdminMemberActionRequest $request): JsonResponse
    {
        return response()->json($this->members->suspend($user, $request->validated('reason')));
    }

    public function ban(User $user, AdminMemberActionRequest $request): JsonResponse
    {
        return response()->json($this->members->ban($user, $request->validated('reason')));
    }

    public function hideFromDiscovery(User $user): JsonResponse
    {
        return response()->json($this->members->hideFromDiscovery($user));
    }

    public function softDeletePhoto(User $user, UserProfilePhoto $photo): JsonResponse
    {
        if ($photo->user_id !== $user->id) {
            abort(404);
        }

        return response()->json($this->members->softDeletePhoto($user, $photo));
    }

    public function restore(User $user): JsonResponse
    {
        return response()->json($this->members->restore($user));
    }

    public function delete(User $user, AdminMemberDeleteRequest $request): JsonResponse
    {
        return response()->json(
            $this->members->delete($user, $request->validated('reason'), $request->user()),
        );
    }

    public function restartOnboardingTags(User $user, Request $request): JsonResponse
    {
        return response()->json(
            $this->members->restartOnboardingTags($user, LocaleResolver::fromRequest($request)),
        );
    }

    public function allowOnboardingTagRestart(User $user): JsonResponse
    {
        return response()->json($this->members->allowOnboardingTagRestart($user));
    }

    public function sendMessage(User $user, AdminMemberSendMessageRequest $request): JsonResponse
    {
        $result = $this->adminMessages->sendToUser(
            $user,
            trim((string) $request->validated('body')),
            $request->validated('media_ref'),
            queueOnly: false,
            throwOnFailure: true,
        );

        return response()->json([
            'ok' => true,
            'delivery_status' => $result['status'],
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
            'source' => ['nullable', Rule::enum(ReportSource::class)],
            'q' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $filters = [
            'status' => $request->query('status') ? ReportStatus::from($request->query('status')) : null,
            'source' => $request->query('source') ? ReportSource::from($request->query('source')) : null,
            'q' => $request->query('q'),
            'sort' => $request->query('sort', 'newest'),
        ];

        return $this->members->listReports($filters, (int) $request->query('per_page', 20))->response();
    }

    public function updateReport(AdminUpdateReportRequest $request, UserReport $report): JsonResponse
    {
        $status = ReportStatus::from($request->validated('status'));

        return $this->members->updateReport($report, $status)->response();
    }
}
