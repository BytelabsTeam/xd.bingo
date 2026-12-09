// Tracks an in-flight plan purchase across the gateway round-trip.
//
// When the user is redirected to the payment gateway the browser leaves the
// Mini App entirely, so we persist the pending `payment_id` in localStorage.
// After the gateway returns the user to our `return_url` (carrying the
// `payment_return=1` marker) we read it back and resume polling the status.
//
// Keys are scoped by Telegram user id. Legacy unscoped `nahsenas_pending_payment`
// is never read or written.

import { getTelegramViewerId } from '@/platform/lib/viewerId';

const PENDING_KEY_PREFIX = 'nahsenas_pending_payment:';

/** How long a stored pending payment is still worth resuming (30 minutes). */
const PENDING_TTL_MS = 30 * 60 * 1000;

/** Query-string marker appended to the return URL handed to core. */
export const PAYMENT_RETURN_PARAM = 'payment_return';

export interface PendingPayment {
    paymentId: number;
    createdAt: number;
}

function pendingKey(userId: string): string | null {
    if (!userId) {
        return null;
    }
    return `${PENDING_KEY_PREFIX}${userId}`;
}

/** Parse a raw localStorage value into a pending payment, or null if invalid. */
export function parsePendingPayment(raw: string | null): PendingPayment | null {
    if (!raw) {
        return null;
    }
    try {
        const parsed = JSON.parse(raw) as Partial<PendingPayment>;
        const paymentId = Number(parsed?.paymentId);
        const createdAt = Number(parsed?.createdAt);
        if (!Number.isFinite(paymentId) || paymentId <= 0) {
            return null;
        }
        return {
            paymentId,
            createdAt: Number.isFinite(createdAt) ? createdAt : 0,
        };
    } catch {
        return null;
    }
}

/**
 * Decide whether the app should resume a payment on boot, returning the
 * payment id to poll or null. A pending entry is the source of truth (the
 * `payment_return` marker alone has no id to poll); stale or untimestamped
 * entries are ignored.
 *
 * Pure on purpose so it can be unit-tested without a browser.
 */
export function shouldResumePayment(raw: string | null, now: number = Date.now()): number | null {
    const pending = parsePendingPayment(raw);
    if (!pending || pending.createdAt <= 0) {
        return null;
    }
    if (now - pending.createdAt > PENDING_TTL_MS) {
        return null;
    }
    return pending.paymentId;
}

/** True when the current location carries the gateway return marker. */
export function hasReturnMarker(search: string): boolean {
    return new URLSearchParams(search).has(PAYMENT_RETURN_PARAM);
}

// --- Browser-bound wrappers (guarded so importing in node is safe) ---------

function storage(): Storage | null {
    try {
        return typeof localStorage !== 'undefined' ? localStorage : null;
    } catch {
        return null;
    }
}

export function setPendingPayment(paymentId: number): void {
    const key = pendingKey(getTelegramViewerId());
    if (!key) {
        return;
    }
    const payload: PendingPayment = { paymentId, createdAt: Date.now() };
    storage()?.setItem(key, JSON.stringify(payload));
}

export function getPendingPayment(): PendingPayment | null {
    const key = pendingKey(getTelegramViewerId());
    if (!key) {
        return null;
    }
    const raw = storage()?.getItem(key) ?? null;
    const pending = parsePendingPayment(raw);
    if (!pending) {
        return null;
    }
    if (shouldResumePayment(raw) === null) {
        clearPendingPayment();
        return null;
    }
    return pending;
}

export function clearPendingPayment(): void {
    const key = pendingKey(getTelegramViewerId());
    if (key) {
        storage()?.removeItem(key);
    }
}

/** Build the return URL handed to core for the current Mini App location. */
export function buildReturnUrl(): string {
    const url = new URL(window.location.href);
    url.searchParams.set(PAYMENT_RETURN_PARAM, '1');
    return url.toString();
}
