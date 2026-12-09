<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\AdminGrantSubscriptionRequest;
use App\Http\Requests\Api\Admin\AdminPlanEntitlementRequest;
use App\Http\Requests\Api\Admin\AdminPlanPriceRequest;
use App\Http\Requests\Api\Admin\AdminPlanUpdateRequest;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\AdminPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdminPlanController extends Controller
{
    public function __construct(
        private readonly AdminPlanService $plans,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json($this->plans->list());
    }

    public function show(Plan $plan): JsonResponse
    {
        return response()->json($this->plans->show($plan));
    }

    public function update(Plan $plan, AdminPlanUpdateRequest $request): JsonResponse
    {
        return response()->json($this->plans->updatePlan($plan, $request->validated()));
    }

    public function upsertPrice(Plan $plan, AdminPlanPriceRequest $request): JsonResponse
    {
        return response()->json($this->plans->upsertPrice($plan, $request->validated()));
    }

    public function upsertEntitlement(Plan $plan, AdminPlanEntitlementRequest $request): JsonResponse
    {
        return response()->json($this->plans->upsertEntitlement($plan, $request->validated()));
    }

    public function member(User $user): JsonResponse
    {
        return response()->json($this->plans->memberSnapshot($user));
    }

    public function grant(User $user, AdminGrantSubscriptionRequest $request): JsonResponse
    {
        $plan = Plan::query()->findOrFail((int) $request->validated('plan_id'));
        $endsAt = Carbon::parse($request->validated('ends_at'));

        return response()->json(
            $this->plans->grant($user, $plan, $endsAt, $request->user(), $request->validated('note') ?? null),
            201,
        );
    }

    public function revoke(User $user, Request $request): JsonResponse
    {
        return response()->json($this->plans->revoke($user, $request->input('reason')));
    }
}
