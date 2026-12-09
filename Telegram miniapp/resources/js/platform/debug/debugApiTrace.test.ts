import { describe, expect, it } from 'vitest';
import {
    isRequestFailed,
    MAX_BODY_LENGTH,
    redactSensitive,
    resolveRequestTarget,
    truncateDebugBody,
} from '@/platform/debug/debugApiTrace';
import type { DebugRequestEntry } from '@/platform/debug/debugStore';

describe('debugApiTrace', () => {
    it('redacts sensitive keys', () => {
        const out = redactSensitive({
            token: 'secret-token',
            nested: { authorization: 'Bearer xyz', ok: true },
        }) as Record<string, unknown>;

        expect(out.token).toBe('[REDACTED]');
        expect((out.nested as Record<string, unknown>).authorization).toBe('[REDACTED]');
        expect((out.nested as Record<string, unknown>).ok).toBe(true);
    });

    it('truncates long JSON bodies', () => {
        const long = 'x'.repeat(MAX_BODY_LENGTH + 50);
        const result = truncateDebugBody(long);

        expect(result).toContain('…[truncated]');
        expect(result!.length).toBeLessThan(long.length);
    });

    it('stringifies objects for debug output', () => {
        const result = truncateDebugBody({ success: true, count: 3 });
        expect(result).toContain('"success": true');
        expect(result).toContain('"count": 3');
    });

    it('resolves request targets from url', () => {
        expect(resolveRequestTarget('/api/auth/telegram')).toBe('auth');
        expect(resolveRequestTarget('/api/miniapp/stranger/support/contact')).toBe('platform');
        expect(resolveRequestTarget('/api/dev/bot-preview')).toBe('platform');
    });

    it('classifies failed requests', () => {
        const ok: DebugRequestEntry = {
            id: 1,
            ts: '',
            method: 'GET',
            url: '/x',
            target: 'core',
            status: 200,
            durationMs: 1,
            ok: true,
        };
        const fail: DebugRequestEntry = {
            ...ok,
            id: 2,
            status: 422,
            ok: false,
        };

        expect(isRequestFailed(ok)).toBe(false);
        expect(isRequestFailed(fail)).toBe(true);
    });
});
