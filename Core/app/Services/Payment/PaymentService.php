<?php

namespace App\Services\Payment;

use App\DTO\Payment\GatewayVerifyResult;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Models\Payment;
use App\Models\User;
use App\Enums\MemberEventType;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Plan\PlanPriceCalculator;
use App\Services\Plan\SubscriptionActivationService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PlanPriceCalculator $planPricing,
        private readonly SubscriptionActivationService $subscriptions,
        private readonly NahsenasMetrics $metrics,
        private readonly IntegrationEventDispatcher $events,
    ) {}

    /**
     * Create a pending payment and a remote invoice, returning the payment with
     * its gateway redirect link populated. The price is computed from the plan
     * price + discount and snapshotted onto the payment.
     */
    public function initiate(
        User $user,
        \App\Models\PlanPrice $planPrice,
        ?string $returnUrl = null,
        ?Platform $platform = null,
        ?PaymentGateway $gateway = null,
    ): Payment {
        $planPrice->loadMissing('plan');

        if (! $planPrice->is_active || $planPrice->plan === null || ! $planPrice->plan->is_active || $planPrice->plan->is_free_tier) {
            throw new BusinessRuleException(
                'This plan is not available.',
                ApiErrorCode::PlanInactive,
            );
        }

        $priced = $this->planPricing->priced($planPrice);
        $minAmount = (int) config('nahsenas.payment.min_amount_irr', 100000);

        if ($priced->finalAmountIrr < $minAmount) {
            throw new BusinessRuleException(
                "The amount must be at least {$minAmount} Rial.",
                ApiErrorCode::PaymentAmountTooLow,
                ['min_amount_irr' => $minAmount],
            );
        }

        $driver = $this->gateways->driver($gateway);

        $payment = Payment::query()->create([
            'user_id' => $user->id,
            'plan_price_id' => $planPrice->id,
            'gateway' => $driver->identifier(),
            'status' => PaymentStatus::Pending,
            'base_amount_irr' => $priced->baseAmountIrr,
            'discount_type' => $priced->discountType,
            'discount_value' => $priced->discountValue,
            'discount_amount_irr' => $priced->discountAmountIrr,
            'amount_irr' => $priced->finalAmountIrr,
            'platform' => $platform ?? $user->active_platform,
            'return_url' => $returnUrl,
            'meta' => [
                'plan_id' => $planPrice->plan_id,
                'plan_code' => $planPrice->plan->code,
                'duration' => $planPrice->duration->value,
            ],
        ]);

        try {
            log::info('payment.initiate.gateway_request', [
                'payment_id' => $payment->id,
                'gateway' => $driver->identifier()->value,
            ]);
            $result = $driver->createInvoice($payment);
        } catch (\Throwable $e) {
            Log::error('payment.initiate.gateway_error', [
                'payment_id' => $payment->id,
                'gateway' => $driver->identifier()->value,
                'error' => $e->getMessage(),
            ]);

            $payment->update(['status' => PaymentStatus::Failed]);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementPaymentFailed($driver->identifier()->value, 'gateway_error');
            }

            throw new BusinessRuleException(
                'Could not start the payment. Please try again.',
                ApiErrorCode::PaymentGatewayError,
            );
        }

        $payment->update([
            'gateway_invoice_id' => $result->invoiceId,
            'gateway_payment_link' => $result->paymentLink,
            'meta' => array_merge($payment->meta ?? [], [
                'final_amount' => $result->finalAmount,
            ]),
        ]);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementPaymentInitiated($driver->identifier()->value);
        }

        $payment = $payment->refresh();
        $this->notifyPayment($user, $payment, MemberEventType::PaymentInitiated);

        return $payment;
    }

    /**
     * Handle an inbound gateway webhook. The {token} is the global per-gateway
     * secret embedded in the configured webhook URL. We always re-verify the
     * invoice with the gateway before crediting, and the credit is idempotent.
     *
     * @param  array<string, mixed>  $payload
     * @return array{handled: bool, payment: ?Payment}
     */
    public function handleWebhook(PaymentGateway $gateway, string $token, array $payload): array
    {
        if (! $this->tokenMatches($gateway, $token)) {
            Log::error('payment.webhook.invalid_token', ['gateway' => $gateway->value]);
            $this->recordWebhook($gateway, 'invalid_token');

            return ['handled' => false, 'payment' => null];
        }

        $invoiceId = $payload['invoice_id'] ?? null;

        if ($invoiceId === null) {
            $this->recordWebhook($gateway, 'malformed');

            return ['handled' => false, 'payment' => null];
        }

        $payment = Payment::query()
            ->where('gateway', $gateway->value)
            ->where('gateway_invoice_id', (string) $invoiceId)
            ->first();

        if ($payment === null) {
            Log::error('payment.webhook.unknown_invoice', [
                'gateway' => $gateway->value,
                'invoice_id' => $invoiceId,
            ]);
            $this->recordWebhook($gateway, 'unknown_invoice');

            return ['handled' => false, 'payment' => null];
        }

        $this->recordWebhook($gateway, 'accepted');

        return ['handled' => true, 'payment' => $this->confirmFromGateway($payment, $payload)];
    }

    /**
     * Re-verify a payment with its gateway and credit coins if it is paid.
     * Shared by the real webhook and the local mock gateway. Idempotent.
     *
     * @param  array<string, mixed>|null  $webhookPayload  The authenticated webhook
     *         body, when this confirm was triggered by a webhook. Used as a fallback
     *         source of truth when the gateway's GET re-verify lags behind the push.
     */
    public function confirmFromGateway(Payment $payment, ?array $webhookPayload = null): Payment
    {
        // Idempotent: already credited.
        if ($payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        try {
            $verification = $this->gateways->driver($payment->gateway)->verify($payment);
        } catch (\Throwable $e) {
            
            // A failed re-verify must never silently swallow a real payment.
            // Log loudly and leave the payment Pending so the gateway retries.
            Log::error('payment.webhook.verify_error', [
                'payment_id' => $payment->id,
                'gateway' => $payment->gateway->value,
                'invoice_id' => $payment->gateway_invoice_id,
                'error' => $e->getMessage(),
            ]);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementPaymentFailed($payment->gateway->value, 'verify_error');
            }

            return $payment;
        }

        if (! $verification->paid) {
            // Reflect a terminal non-paid status if the gateway reports one.
            if ($verification->status->isTerminal() && $payment->status === PaymentStatus::Pending) {
                $payment->update(['status' => $verification->status]);

                if ($this->metrics->enabled()) {
                    $this->metrics->incrementPaymentFailed($payment->gateway->value, strtolower($verification->status->value));
                }

                return $payment->refresh();
            }

            // Non-terminal (Pending/unknown) re-verify result. BluePay pushes a PAID
            // webhook before its own GET invoice endpoint reflects the new status, so
            // the re-verify can still report PENDING for a genuinely paid invoice. In
            // that race we trust the authenticated webhook body — but only when it
            // explicitly reports PAID and its amount matches our snapshot, so the
            // anti-tampering amount check still gates crediting.
            if ($webhookPayload !== null
                && $this->webhookReportsPaid($webhookPayload)
                && $this->amountMatchesRaw($payment, $webhookPayload)) {
                Log::warning('payment.webhook.trusted_over_verify', [
                    'payment_id' => $payment->id,
                    'gateway' => $payment->gateway->value,
                    'invoice_id' => $payment->gateway_invoice_id,
                    'verify_status' => $verification->status->value,
                    'webhook' => $webhookPayload,
                ]);

                return $this->markPaid($payment);
            }

            return $payment->refresh();
        }

        if (! $this->gatewayAmountMatches($payment, $verification)) {
            if ($this->gatewayHasAmountData($payment, $verification)) {
                Log::error('payment.webhook.amount_mismatch', [
                    'payment_id' => $payment->id,
                    'expected_amount_irr' => $payment->amount_irr,
                    'expected_final_amount' => $payment->meta['final_amount'] ?? null,
                    'reported' => $verification->raw,
                ]);

                if ($this->metrics->enabled()) {
                    $this->metrics->incrementPaymentFailed($payment->gateway->value, 'amount_mismatch');
                }
            } else {
                Log::warning('payment.webhook.no_amount_reported', [
                    'payment_id' => $payment->id,
                    'gateway' => $payment->gateway->value,
                ]);

                if ($this->metrics->enabled()) {
                    $this->metrics->incrementPaymentFailed($payment->gateway->value, 'no_amount_reported');
                }
            }

            return $payment;
        }

        return $this->markPaid($payment);
    }

    /**
     * Atomically mark a payment as paid and activate the purchased plan. Safe to
     * call concurrently — the row lock + status check make activation exactly-once.
     */
    public function markPaid(Payment $payment): Payment
    {
        $result = DB::transaction(function () use ($payment): array {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::Paid) {
                return ['payment' => $locked, 'credited' => false];
            }

            $user = User::query()->findOrFail($locked->user_id);
            $this->subscriptions->activateFromPayment($locked);

            $locked->update([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);

            Log::info('payment.completed', [
                'payment_id' => $locked->id,
                'user_id' => $user->id,
                'plan_price_id' => $locked->plan_price_id,
                'amount_irr' => $locked->amount_irr,
            ]);

            return ['payment' => $locked->refresh(), 'credited' => true];
        });

        /** @var Payment $paid */
        $paid = $result['payment'];

        if ($result['credited']) {
            if ($this->metrics->enabled()) {
                $this->metrics->incrementPaymentCompleted($payment->gateway->value);
                $this->metrics->incrementSubscriptionActivated('purchase');
                $this->metrics->addPaymentRevenue($payment->gateway->value, (int) $paid->amount_irr);
            }

            $user = User::query()->find($paid->user_id);
            if ($user !== null) {
                $this->notifyPayment($user, $paid, MemberEventType::PaymentCompleted);
            }
        }

        return $paid;
    }

    /**
     * Admin force-confirm: activate the plan even when the gateway never reported Paid.
     * (e.g. user paid but webhook/verify failed). Idempotent via markPaid().
     */
    public function adminMarkPaid(Payment $payment): Payment
    {
        return $this->markPaid($payment);
    }

    /**
     * @return list<Payment>
     */
    public function listForMember(User $member, ?array $statuses = null, int $limit = 20): array
    {
        $query = Payment::query()
            ->where('user_id', $member->id)
            ->orderByDesc('id')
            ->limit(max(1, min(50, $limit)));

        if ($statuses !== null && $statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        return $query->get()->all();
    }

    private function notifyPayment(User $user, Payment $payment, MemberEventType $eventType): void
    {
        $telegramExternalId = $user->platforms()
            ->where('platform', Platform::Telegram)
            ->value('external_user_id');

        $payload = [
            'payment_id' => $payment->id,
            'status' => $payment->status->value,
            'amount_irr' => $payment->amount_irr,
            'plan_price_id' => $payment->plan_price_id,
            'gateway' => $payment->gateway->value,
            'display_name' => $user->display_name,
            'telegram_chat_id' => $telegramExternalId,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
        ];

        try {
            $this->events->dispatchToAllLinkedPlatforms($eventType, $user, $payload);
        } catch (\Throwable $e) {
            Log::warning('payment.notify_failed', [
                'payment_id' => $payment->id,
                'event' => $eventType->value,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Cancel a still-pending payment at the buyer's request — e.g. they abandoned
     * the gateway and the platform surfaced a "cancel" action. BluePay never pushes
     * a webhook for an abandoned invoice, so without this the payment would poll as
     * Pending forever.
     *
     * We re-verify with the gateway first, so the buyer's intent never overrides
     * the gateway's truth: a genuinely paid invoice is credited and any status the
     * gateway already reports as terminal is reflected. Only a still-pending invoice
     * is moved to Canceled. Idempotent and terminal-safe — an already-terminal
     * payment is returned unchanged. This changes our local status only; the remote
     * invoice is left untouched and a later PAID webhook still credits it.
     */
    public function cancel(Payment $payment): Payment
    {
        if ($payment->status->isTerminal()) {
            return $payment;
        }

        $payment = $this->confirmFromGateway($payment);

        if ($payment->status->isTerminal()) {
            return $payment;
        }

        $payment->update(['status' => PaymentStatus::Canceled]);

        Log::info('payment.canceled_by_user', [
            'payment_id' => $payment->id,
            'gateway' => $payment->gateway->value,
            'invoice_id' => $payment->gateway_invoice_id,
        ]);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementPaymentFailed($payment->gateway->value, 'canceled_by_user');
        }

        return $payment->refresh();
    }

    private function gatewayAmountMatches(Payment $payment, GatewayVerifyResult $verification): bool
    {
        return $this->amountMatchesRaw($payment, $verification->raw);
    }

    /**
     * Whether a reported amount (from a verify response or a webhook body) matches
     * the price we snapshotted on the payment. Prefers the base `amount` and falls
     * back to the gateway's `final_amount` (base + fees) against our create-time snapshot.
     *
     * @param  array<string, mixed>  $raw
     */
    private function amountMatchesRaw(Payment $payment, array $raw): bool
    {
        if (isset($raw['amount'])) {
            return (int) $raw['amount'] === $payment->amount_irr;
        }

        if (isset($raw['final_amount'], $payment->meta['final_amount'])) {
            return (int) $raw['final_amount'] === (int) $payment->meta['final_amount'];
        }

        return false;
    }

    /**
     * Whether an inbound webhook body explicitly asserts the invoice is paid.
     *
     * @param  array<string, mixed>  $payload
     */
    private function webhookReportsPaid(array $payload): bool
    {
        return strtoupper((string) ($payload['status'] ?? '')) === 'PAID';
    }

    private function gatewayHasAmountData(Payment $payment, GatewayVerifyResult $verification): bool
    {
        $raw = $verification->raw;

        return isset($raw['amount'])
            || (isset($raw['final_amount'], $payment->meta['final_amount']));
    }

    private function recordWebhook(PaymentGateway $gateway, string $result): void
    {
        if ($this->metrics->enabled()) {
            $this->metrics->incrementPaymentWebhook($gateway->value, $result);
        }
    }

    private function tokenMatches(PaymentGateway $gateway, string $token): bool
    {
        $expected = config("nahsenas.payment.gateways.{$this->gatewayConfigKey($gateway)}.webhook_token");

        if (empty($expected)) {
            return false;
        }

        return hash_equals((string) $expected, $token);
    }

    private function gatewayConfigKey(PaymentGateway $gateway): string
    {
        return strtolower($gateway->value);
    }
}
