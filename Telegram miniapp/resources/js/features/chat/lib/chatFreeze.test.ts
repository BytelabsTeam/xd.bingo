import { describe, expect, it } from 'vitest';
import {
    closingSystemSessionPatch,
    isChatFrozen,
    isClosingSystemMessage,
    mayApplyInboundChatMutation,
    sessionPatchFromInboxItem,
} from './chatFreeze';
import type { ChatInboxItem, ChatSession } from '../types';

const baseSession = (overrides: Partial<ChatSession> = {}): ChatSession => ({
    id: 1,
    status: 'Active',
    ...overrides,
});

const inboxItem = (overrides: Partial<ChatInboxItem> = {}): ChatInboxItem => ({
    session_id: 1,
    is_active: false,
    ...overrides,
});

describe('isChatFrozen', () => {
    it('is false for an active unblocked session', () => {
        expect(isChatFrozen(baseSession())).toBe(false);
    });

    it('is true when Ended, unmatched, blocked, or partner deleted', () => {
        expect(isChatFrozen(baseSession({ status: 'Ended' }))).toBe(true);
        expect(isChatFrozen(baseSession({ unmatched: true }))).toBe(true);
        expect(isChatFrozen(baseSession({ block_status: { is_blocked_by_me: true } }))).toBe(true);
        expect(isChatFrozen(baseSession({ block_status: { is_blocked_by_them: true } }))).toBe(true);
        expect(isChatFrozen(baseSession({ partner: { account_status: 'Deleted' } }))).toBe(true);
    });
});

describe('mayApplyInboundChatMutation', () => {
    it('allows Active threads and blocks frozen ones', () => {
        expect(mayApplyInboundChatMutation(baseSession())).toBe(true);
        expect(mayApplyInboundChatMutation(baseSession({ status: 'Ended' }))).toBe(false);
    });
});

describe('isClosingSystemMessage / closingSystemSessionPatch', () => {
    it('recognizes Blocked and Unmatched', () => {
        expect(isClosingSystemMessage({ content_type: 'System', system_event: 'Blocked' })).toBe(true);
        expect(isClosingSystemMessage({ content_type: 'System', system_event: 'Unmatched' })).toBe(true);
        expect(isClosingSystemMessage({ content_type: 'Text', system_event: 'Blocked' })).toBe(false);
    });

    it('marks Blocked as Ended + blocked_by_them', () => {
        const patched = closingSystemSessionPatch(baseSession(), 'Blocked');
        expect(patched.status).toBe('Ended');
        expect(patched.block_status?.is_blocked_by_them).toBe(true);
    });

    it('marks Unmatched as Ended + unmatched', () => {
        const patched = closingSystemSessionPatch(baseSession(), 'Unmatched');
        expect(patched.status).toBe('Ended');
        expect(patched.unmatched).toBe(true);
    });
});

describe('sessionPatchFromInboxItem', () => {
    it('does not freeze when only is_active is false (stale denorm)', () => {
        expect(sessionPatchFromInboxItem(baseSession(), inboxItem({ is_active: false }))).toBeNull();
    });

    it('freezes when inbox status is Ended', () => {
        const patched = sessionPatchFromInboxItem(
            baseSession(),
            inboxItem({ status: 'Ended', ended_at: '2026-08-04T01:00:00+00:00' }),
        );
        expect(patched?.status).toBe('Ended');
        expect(patched?.ended_at).toBe('2026-08-04T01:00:00+00:00');
    });

    it('freezes when unmatched even without status', () => {
        const patched = sessionPatchFromInboxItem(
            baseSession(),
            inboxItem({ unmatched: true, unmatched_at: '2026-08-04T01:00:00+00:00' }),
        );
        expect(patched?.status).toBe('Ended');
        expect(patched?.unmatched).toBe(true);
    });

    it('unfreezes a falsely Ended session when inbox reports Active', () => {
        const patched = sessionPatchFromInboxItem(
            baseSession({ status: 'Ended' }),
            inboxItem({ status: 'Active', is_active: false }),
        );
        expect(patched?.status).toBe('Active');
        expect(patched?.ended_at).toBeNull();
    });

    it('does not unfreeze when blocked or unmatched locally', () => {
        expect(
            sessionPatchFromInboxItem(
                baseSession({ status: 'Ended', block_status: { is_blocked_by_me: true } }),
                inboxItem({ status: 'Active' }),
            ),
        ).toBeNull();
        expect(
            sessionPatchFromInboxItem(
                baseSession({ status: 'Ended', unmatched: true }),
                inboxItem({ status: 'Active' }),
            ),
        ).toBeNull();
    });
});
