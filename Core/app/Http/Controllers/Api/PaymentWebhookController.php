<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
    ) {}

    /**
     * Inbound BluePay webhook. The {token} path segment is the shared secret
     * configured in the BluePay dashboard URL. We re-verify before crediting,
     * and respond 200 on any accepted/duplicate event per BluePay guidance.
     */
    public function blupay(Request $request, string $token): JsonResponse
    {
        Log::info('payment.webhook.receive', [
            'token' => $token,
            'request' => $request->all(),
        ]);

        $result = $this->payments->handleWebhook(
            PaymentGateway::Blupay,
            $token,
            $request->all(),
        );

        if (! $result['handled']) {
            return response()->json(['received' => false], 400);
        }

        return response()->json(['received' => true], 200);
    }

    /**
     * Inbound Mock-gateway webhook. Local-only: it follows the exact same path
     * as the BluePay webhook so the mock simulator has no separate business
     * logic. The mock checkout page (MockPaymentController::show) posts here
     * with the invoice id and the simulated outcome; we re-verify and credit
     * through the shared handleWebhook(). Production is unaffected because the
     * Mock gateway never issues payments there.
     */
    public function mock(Request $request, string $token): JsonResponse
    {
        $result = $this->payments->handleWebhook(
            PaymentGateway::Mock,
            $token,
            $request->all(),
        );

        if (! $result['handled']) {
            return response()->json(['received' => false], 400);
        }

        return response()->json(['received' => true], 200);
    }
}
