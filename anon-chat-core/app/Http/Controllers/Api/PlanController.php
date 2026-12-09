<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PlanPurchaseInitiateRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PlanCatalogResource;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use App\Services\Plan\PlanCatalogService;
use App\Services\Plan\PlanEntitlementService;
use App\Services\Plan\PlanGateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function __construct(
        private readonly PlanCatalogService $catalog,
        private readonly PlanEntitlementService $entitlements,
        private readonly PlanGateService $gate,
        private readonly PaymentService $payments,
    ) {}

    public function index(): JsonResponse
    {
        $plans = $this->catalog->purchasablePlans();
        $payload = [];

        foreach ($plans as $plan) {
            $payload[] = (new PlanCatalogResource([
                'plan' => $plan,
                'prices' => $this->catalog->pricedPricesFor($plan),
                'entitlements' => $this->entitlements->mapForPlan($plan),
            ]))->resolve();
        }

        return response()->json($payload);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->gate->snapshot($request->user()));
    }

    public function initiatePurchase(PlanPurchaseInitiateRequest $request): JsonResponse
    {
        $price = $this->catalog->findPrice((int) $request->validated('plan_price_id'));
        abort_if($price === null, 404);

        $payment = $this->payments->initiate(
            $request->user(),
            $price,
            $request->validated('return_url'),
        );

        return response()->json([
            'payment_id' => $payment->id,
            'redirect_url' => $payment->gateway_payment_link,
            'status' => $payment->status->value,
        ], 201);
    }

    public function purchaseStatus(Request $request, Payment $payment): JsonResponse
    {
        abort_if($payment->user_id !== $request->user()->id, 404);

        return response()->json(new PaymentResource($payment));
    }

    public function cancelPurchase(Request $request, Payment $payment): JsonResponse
    {
        abort_if($payment->user_id !== $request->user()->id, 404);

        return response()->json(new PaymentResource($this->payments->cancel($payment)));
    }
}
