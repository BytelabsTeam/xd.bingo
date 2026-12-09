<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Models\User;
use App\Services\Admin\AdminAnalyticsService;
use App\Services\Admin\AdminEconomyService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Platform-integration endpoints for Telegram/Bale bots that need admin-style
 * economy/payment ops without a Sanctum admin login. Auth is the platform
 * integration secret (Bearer), same as other /api/integration routes.
 */
class IntegrationOpsController extends Controller
{
    public function __construct(
        private readonly AdminEconomyService $economy,
        private readonly AdminAnalyticsService $analytics,
        private readonly PaymentService $payments,
    ) {}

    public function revenueReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'granularity' => ['nullable', Rule::in(['day', 'week', 'month', 'year', 'auto'])],
            'plan_code' => ['nullable', 'string', Rule::in(['pro', 'plus', 'ultra'])],
            'duration' => ['nullable', 'string', Rule::in(['1_month', '6_months', '1_year'])],
        ]);

        $from = isset($validated['from']) ? Carbon::parse($validated['from']) : null;
        $to = isset($validated['to']) ? Carbon::parse($validated['to']) : null;

        return response()->json($this->economy->revenueReport(
            $from,
            $to,
            $validated['granularity'] ?? 'auto',
            $validated['plan_code'] ?? null,
            $validated['duration'] ?? null,
        ));
    }

    public function analyticsOverview(): JsonResponse
    {
        return response()->json($this->analytics->overview());
    }

    public function memberPayments(User $user, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'array'],
            'status.*' => ['string', Rule::in(['Pending', 'Paid', 'Failed', 'Expired', 'Canceled'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $rows = $this->payments->listForMember(
            $user,
            $validated['status'] ?? null,
            (int) ($validated['limit'] ?? 20),
        );

        return response()->json([
            'data' => PaymentResource::collection(collect($rows))->resolve(),
        ]);
    }

    public function markPaymentPaid(Payment $payment): JsonResponse
    {
        $paid = $this->payments->adminMarkPaid($payment);

        return (new PaymentResource($paid))->response();
    }
}
