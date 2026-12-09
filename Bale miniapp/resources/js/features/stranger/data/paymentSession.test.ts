import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    getPendingPayment,
    hasReturnMarker,
    parsePendingPayment,
    setPendingPayment,
    shouldResumePayment,
} from './paymentSession';
import { TOKEN_USER_KEY } from '@/platform/api/endpoints';

const VIEWER = 'tg-user-99';
const PENDING_KEY = `nahsenas_pending_payment:${VIEWER}`;
const LEGACY_KEY = 'nahsenas_pending_payment';

function createMemoryStorage(): Storage {
    const map = new Map<string, string>();
    return {
        get length() {
            return map.size;
        },
        clear: () => map.clear(),
        getItem: (key: string) => map.get(key) ?? null,
        key: (index: number) => [...map.keys()][index] ?? null,
        removeItem: (key: string) => {
            map.delete(key);
        },
        setItem: (key: string, value: string) => {
            map.set(key, value);
        },
    };
}

describe('parsePendingPayment', () => {
    it('parses a valid stored payment', () => {
        expect(parsePendingPayment(JSON.stringify({ paymentId: 88, createdAt: 1000 }))).toEqual({
            paymentId: 88,
            createdAt: 1000,
        });
    });

    it('returns null for missing, malformed, or invalid values', () => {
        expect(parsePendingPayment(null)).toBeNull();
        expect(parsePendingPayment('not json')).toBeNull();
        expect(parsePendingPayment(JSON.stringify({ paymentId: 0 }))).toBeNull();
        expect(parsePendingPayment(JSON.stringify({ paymentId: -5 }))).toBeNull();
        expect(parsePendingPayment(JSON.stringify({ foo: 'bar' }))).toBeNull();
    });
});

describe('shouldResumePayment', () => {
    const now = 10_000_000;
    const thirtyOneMinutes = 31 * 60 * 1000;

    it('returns the payment id for a fresh pending payment', () => {
        const raw = JSON.stringify({ paymentId: 88, createdAt: now - 1000 });
        expect(shouldResumePayment(raw, now)).toBe(88);
    });

    it('ignores an expired pending payment', () => {
        const raw = JSON.stringify({ paymentId: 88, createdAt: now - thirtyOneMinutes });
        expect(shouldResumePayment(raw, now)).toBeNull();
    });

    it('does not resume when no timestamp is present', () => {
        const raw = JSON.stringify({ paymentId: 42 });
        expect(shouldResumePayment(raw, now)).toBeNull();
    });

    it('returns null when there is nothing pending', () => {
        expect(shouldResumePayment(null, now)).toBeNull();
    });
});

describe('getPendingPayment', () => {
    let memory: Storage;
    let session: Storage;

    beforeEach(() => {
        memory = createMemoryStorage();
        session = createMemoryStorage();
        session.setItem(TOKEN_USER_KEY, VIEWER);
        vi.stubGlobal('localStorage', memory);
        vi.stubGlobal('sessionStorage', session);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns a fresh pending payment for the current viewer', () => {
        setPendingPayment(88);
        expect(getPendingPayment()?.paymentId).toBe(88);
        expect(memory.getItem(PENDING_KEY)).toBeTruthy();
    });

    it('clears and returns null for an expired pending payment', () => {
        const thirtyOneMinutesAgo = Date.now() - 31 * 60 * 1000;
        memory.setItem(
            PENDING_KEY,
            JSON.stringify({ paymentId: 88, createdAt: thirtyOneMinutesAgo }),
        );

        expect(getPendingPayment()).toBeNull();
        expect(memory.getItem(PENDING_KEY)).toBeNull();
    });

    it('clears and returns null when createdAt is missing', () => {
        memory.setItem(PENDING_KEY, JSON.stringify({ paymentId: 42 }));

        expect(getPendingPayment()).toBeNull();
        expect(memory.getItem(PENDING_KEY)).toBeNull();
    });

    it('ignores legacy unscoped pending payment keys', () => {
        memory.setItem(
            LEGACY_KEY,
            JSON.stringify({ paymentId: 88, createdAt: Date.now() }),
        );

        expect(getPendingPayment()).toBeNull();
    });

    it('returns null when viewer id is missing', () => {
        session.removeItem(TOKEN_USER_KEY);
        setPendingPayment(88);
        expect(getPendingPayment()).toBeNull();
        expect(memory.getItem(PENDING_KEY)).toBeNull();
    });
});

describe('hasReturnMarker', () => {
    it('detects the gateway return marker in the query string', () => {
        expect(hasReturnMarker('?payment_return=1')).toBe(true);
        expect(hasReturnMarker('?foo=bar&payment_return=1')).toBe(true);
    });

    it('is false without the marker', () => {
        expect(hasReturnMarker('?foo=bar')).toBe(false);
        expect(hasReturnMarker('')).toBe(false);
    });
});
