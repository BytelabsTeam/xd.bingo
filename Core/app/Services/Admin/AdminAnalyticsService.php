<?php

namespace App\Services\Admin;

use App\Enums\ChatSessionStatus;
use App\Enums\Platform;
use App\Enums\VerificationStatus;
use App\Http\Resources\AdminAnalyticsOverviewResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserPlatform;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsService
{
    public function overview(): AdminAnalyticsOverviewResource
    {
        $totalMembers = User::query()->where('is_admin', false)->count();
        $verifiedCount = User::query()
            ->where('is_admin', false)
            ->where('verification_status', VerificationStatus::Verified)
            ->count();
        $onboardingCompleted = User::query()
            ->where('is_admin', false)
            ->where('onboarding_completed', true)
            ->count();

        $byPlatform = UserPlatform::query()
            ->select('platform', DB::raw('COUNT(DISTINCT user_id) as count'))
            ->groupBy('platform')
            ->pluck('count', 'platform');

        $activeSessions = ChatSession::query()->where('status', ChatSessionStatus::Active)->count();

        $messagesToday = ChatMessage::withTrashed()
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        $paymentsLast30 = Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->where('paid_at', '>=', now()->subDays(30))
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount_irr), 0) as total_irr')
            ->first();

        $activeSubscriptions = MemberSubscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->count();

        $economy = [
            'payments' => [
                'total_irr' => (int) ($paymentsLast30->total_irr ?? 0),
                'count' => (int) ($paymentsLast30->count ?? 0),
            ],
            'active_subscriptions' => $activeSubscriptions,
        ];

        return new AdminAnalyticsOverviewResource([
            'members' => [
                'total' => $totalMembers,
                'verified_count' => $verifiedCount,
                'verified_percent' => $totalMembers > 0 ? round($verifiedCount / $totalMembers * 100, 1) : 0,
                'onboarding_completed' => $onboardingCompleted,
                'onboarding_incomplete' => max(0, $totalMembers - $onboardingCompleted),
                'by_platform' => collect(Platform::cases())->mapWithKeys(fn (Platform $p) => [
                    $p->value => (int) ($byPlatform[$p->value] ?? 0),
                ]),
            ],
            'engagement' => [
                'active_sessions' => $activeSessions,
                'messages_today' => $messagesToday,
            ],
            'economy' => [
                'last_30_days' => $economy,
            ],
        ]);
    }
}
