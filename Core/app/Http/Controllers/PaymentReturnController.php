<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentReturnController extends Controller
{
    /**
     * Plans landing page the gateway redirects the buyer back to after payment.
     *
     * BluePay's redirect target is a fixed, unauthenticated dashboard URL, but it
     * appends the gateway invoice id (`?invoice_id=...`). We resolve the payment
     * from that id and, when it was started by a platform (its `return_url` is
     * set), bounce the buyer straight back to that platform. For the web app's own
     * purchases there is no `return_url`, so we just serve the plans SPA as usual.
     *
     * Crediting is independent of this redirect — it happens on the gateway
     * webhook, and platforms confirm the final status by polling purchase status.
     */
    public function __invoke(Request $request): RedirectResponse|View
    {
        $invoiceId = $request->query('invoice_id');

        if ($invoiceId !== null) {
            $payment = Payment::query()
                ->where('gateway_invoice_id', (string) $invoiceId)
                ->latest('id')
                ->first();

            if ($payment !== null && $payment->return_url !== null) {
                return redirect()->away($payment->return_url);
            }
        }

        return view('app');
    }
}
