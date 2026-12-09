<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Response;

/**
 * Local-only mock checkout page for the Mock payment gateway. Lets a developer
 * simulate paying (or cancelling) without a third-party sandbox. Guarded so it
 * only responds for payments that actually used the Mock gateway, which never
 * exist in production (default gateway there is Blupay).
 *
 * This is purely the gateway's hosted checkout page: it carries no payment
 * business logic. The pay / cancel buttons post the simulated outcome to the
 * mock webhook (POST /payments/webhook/mock/{token}), which runs the exact same
 * handleWebhook() path as the real BluePay webhook, then return the buyer to
 * the payment's return URL.
 */
class MockPaymentController extends Controller
{
    public function show(Payment $payment): Response
    {
        $this->assertMock($payment);

        $title = $payment->planPrice?->plan?->name ?? 'Plan purchase';
        $amount = number_format((int) $payment->amount_irr);

        $token = (string) config('nahsenas.payment.gateways.mock.webhook_token');
        $webhookUrl = url("/api/payments/webhook/mock/{$token}");
        $invoiceId = (string) $payment->gateway_invoice_id;
        $returnUrl = $this->returnTarget($payment);
        $paid = $payment->status === PaymentStatus::Paid;

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>درگاه پرداخت آزمایشی</title>
<style>
  body { font-family: Tahoma, sans-serif; background: #0f172a; color: #e2e8f0; display: flex; min-height: 100vh; align-items: center; justify-content: center; margin: 0; }
  .card { background: #1e293b; border-radius: 16px; padding: 32px; width: 360px; box-shadow: 0 10px 40px rgba(0,0,0,.4); }
  h1 { font-size: 18px; margin: 0 0 4px; }
  .tag { font-size: 12px; color: #f59e0b; margin-bottom: 20px; }
  .row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #334155; font-size: 14px; }
  .row b { color: #fff; }
  .total { font-size: 20px; font-weight: 700; color: #34d399; }
  button { width: 100%; padding: 12px; border: 0; border-radius: 10px; font-size: 15px; cursor: pointer; margin-top: 12px; }
  .pay { background: #22c55e; color: #052e16; font-weight: 700; }
  .cancel { background: transparent; color: #94a3b8; border: 1px solid #475569; }
  .done { text-align: center; color: #34d399; font-size: 16px; padding: 16px 0; }
</style>
</head>
<body>
  <div class="card">
    <h1>درگاه پرداخت آزمایشی</h1>
    <div class="tag">⚠ محیط لوکال — این درگاه واقعی نیست</div>
    <div class="row"><span>بسته</span><b>{$title}</b></div>
    <div class="row"><span>مبلغ قابل پرداخت</span><b class="total">{$amount} ریال</b></div>
HTML;

        if ($paid) {
            $html .= '<div class="done">این پرداخت قبلاً تکمیل شده است ✓</div>';
        } else {
            // Both buttons post the simulated outcome to the mock webhook (the
            // local stand-in for the gateway's server-to-server callback), then
            // send the buyer back to the return URL — just like a real gateway
            // redirects after processing.
            $webhookJson = json_encode($webhookUrl);
            $invoiceJson = json_encode($invoiceId);
            $returnJson = json_encode($returnUrl);

            $html .= <<<HTML
    <button type="button" class="pay" data-status="PAID">تأیید و پرداخت</button>
    <button type="button" class="cancel" data-status="CANCELED">انصراف</button>
    <script>
      var webhookUrl = {$webhookJson};
      var invoiceId = {$invoiceJson};
      var returnUrl = {$returnJson};
      document.querySelectorAll('button[data-status]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.querySelectorAll('button[data-status]').forEach(function (b) { b.disabled = true; });
          fetch(webhookUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ invoice_id: invoiceId, status: btn.getAttribute('data-status') })
          }).finally(function () { window.location.href = returnUrl; });
        });
      });
    </script>
HTML;
        }

        $html .= '</div></body></html>';

        return response($html);
    }

    private function returnTarget(Payment $payment): string
    {
        return $payment->return_url ?: url("/plans/payment/{$payment->id}");
    }

    private function assertMock(Payment $payment): void
    {
        abort_unless($payment->gateway === PaymentGateway::Mock, 404);
    }
}
