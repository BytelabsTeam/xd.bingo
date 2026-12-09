import { apiGet, apiPost } from '@/platform/api/client';
import { mapPlansMe, mapSubscriptionPlans } from '@/platform/api/coreMappers';
import type {
    Payment,
    PlanMeSnapshot,
    PurchaseInitiateResponse,
    SubscriptionPlan,
} from '@/platform/api/types';
import { useStrangerStore } from '../state/strangerStore';
import { showScreen } from './navigationController';
import {
    buildReturnUrl,
    clearPendingPayment,
    setPendingPayment,
} from '../data/paymentSession';

/** Status-poll cadence and ceiling while waiting for a terminal payment state. */
const POLL_INTERVAL_MS = 2000;
const POLL_MAX_ATTEMPTS = 20; // ~40s

/** Remember which main tab to restore when leaving the plans overlay. */
function capturePlansReturnTab(): void {
    const store = useStrangerStore.getState();
    if (store.currentScreen === 'users') {
        store.setPlansReturnTab(store.activeBottomTab);
        return;
    }
    if (store.plansReturnTab == null) {
        store.setPlansReturnTab('profile');
    }
}

export function openPlans(): void {
    const store = useStrangerStore.getState();
    capturePlansReturnTab();
    showScreen('plans');
    void loadSubscriptionPlans();
    void refreshPlanMe();
}

/** Fetch purchasable catalog from core and store for rendering. */
export async function loadSubscriptionPlans(): Promise<void> {
    const store = useStrangerStore.getState();

    if (store.subscriptionPlansLoading) {
        return;
    }

    store.setSubscriptionPlansLoading(true);

    try {
        const raw = await apiGet<unknown>('/plans');
        const data = mapSubscriptionPlans(raw);
        store.setSubscriptionPlans(data.plans);
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا در بارگذاری پلن‌ها', 'error');
    } finally {
        store.setSubscriptionPlansLoading(false);
    }
}

/** Refresh current subscription / entitlements / quotas from GET /plans/me. */
export async function refreshPlanMe(): Promise<PlanMeSnapshot | null> {
    const store = useStrangerStore.getState();
    try {
        const raw = await apiGet<unknown>('/plans/me');
        const me = mapPlansMe(raw);
        store.applyPlanMe(me);
        return me;
    } catch {
        return null;
    }
}

/**
 * Initiate a purchase: persist the pending payment so we can resume after the
 * gateway round-trip, then redirect the browser to the gateway. Returns false
 * (and surfaces a toast) when initiation fails so the caller can re-enable UI.
 */
export async function startPurchase(planPriceId: number): Promise<boolean> {
    const store = useStrangerStore.getState();

    try {
        const res = await apiPost<PurchaseInitiateResponse>('/plans/purchase/initiate', {
            plan_price_id: planPriceId,
            return_url: buildReturnUrl(),
        });

        if (!res.redirect_url) {
            store.showToast('دریافت لینک درگاه پرداخت ناموفق بود.', 'error');
            return false;
        }

        setPendingPayment(res.payment_id);
        window.location.href = res.redirect_url;
        return true;
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'شروع پرداخت ناموفق بود.', 'error');
        return false;
    }
}

/**
 * Monotonic token identifying the current poll loop. Cancelling a payment (or
 * starting a fresh poll) bumps it so any in-flight loop from a previous run sees a
 * stale token and bails out instead of overwriting the terminal state.
 */
let pollGeneration = 0;

/**
 * Poll a payment's status until it reaches a terminal state (or attempts run
 * out), updating the payment-result screen as it goes. On success refresh plan me
 * and clear the pending marker.
 */
export async function pollPaymentStatus(paymentId: number): Promise<void> {
    const store = useStrangerStore.getState();
    const generation = (pollGeneration += 1);

    for (let attempt = 0; attempt < POLL_MAX_ATTEMPTS; attempt += 1) {
        if (generation !== pollGeneration) {
            return;
        }

        let payment: Payment;
        try {
            payment = await apiGet<Payment>(`/plans/purchase/${paymentId}`);
        } catch (err) {
            store.showToast(err instanceof Error ? err.message : 'بررسی وضعیت پرداخت ناموفق بود.', 'error');
            return;
        }

        if (generation !== pollGeneration) {
            return;
        }

        store.setPaymentResult(payment);

        if (payment.status !== 'Pending') {
            if (payment.status === 'Paid') {
                void refreshPlanMe();
            }
            clearPendingPayment();
            return;
        }

        await delay(POLL_INTERVAL_MS);
    }
}

/** Open the result screen and resume polling a returning payment. */
export function openPaymentResult(paymentId: number): void {
    const store = useStrangerStore.getState();
    store.setPaymentResult(null);
    store.setActivePaymentId(paymentId);
    store.setPaymentCanceling(false);
    showScreen('payment-result');
    void pollPaymentStatus(paymentId);
}

/**
 * Cancel the pending payment the user abandoned at the gateway. Core re-verifies
 * with the gateway first, so the returned status is authoritative.
 */
export async function cancelPendingPayment(): Promise<void> {
    const store = useStrangerStore.getState();
    const paymentId = store.activePaymentId;

    if (!paymentId || store.paymentCanceling) {
        return;
    }

    pollGeneration += 1;
    store.setPaymentCanceling(true);

    try {
        const payment = await apiPost<Payment>(`/plans/purchase/${paymentId}/cancel`);
        store.setPaymentResult(payment);
        if (payment.status === 'Paid') {
            void refreshPlanMe();
        }
        clearPendingPayment();
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'لغو پرداخت ناموفق بود.', 'error');
        void pollPaymentStatus(paymentId);
    } finally {
        store.setPaymentCanceling(false);
    }
}

export type { SubscriptionPlan };

function delay(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
