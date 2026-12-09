import type { ChatInboxItem, ChatMessage, ChatSession } from '../types';

/** System events that transition an Active thread into a frozen (non-messageable) state. */
export const CLOSING_SYSTEM_EVENTS = new Set(['Blocked', 'Unmatched']);

/**
 * True when the member can no longer send in this thread and inbound chat
 * mutations must not grow / mutate the local message list (contract 5.19.0 / 5.19.1).
 *
 * Partner-deleted check is inlined (not via partnerDeleted helpers) so this
 * module stays free of strangerStore and can be unit-tested in Vitest's node env.
 */
export function isChatFrozen(session: ChatSession | null | undefined): boolean {
    if (!session) {
        return false;
    }

    if (session.status === 'Ended') {
        return true;
    }

    if (session.unmatched) {
        return true;
    }

    const block = session.block_status;
    if (block?.is_blocked_by_me || block?.is_blocked_by_them) {
        return true;
    }

    if (session.partner?.account_status === 'Deleted') {
        return true;
    }

    return false;
}

export function isClosingSystemMessage(message: Pick<ChatMessage, 'content_type' | 'system_event'> | null | undefined): boolean {
    if (!message || message.content_type !== 'System') {
        return false;
    }

    return Boolean(message.system_event && CLOSING_SYSTEM_EVENTS.has(message.system_event));
}

/**
 * Whether an inbound realtime payload may update the thread.
 * Frozen threads drop everything; Active threads still accept closing system lines once
 * (caller applies the closing patch after merge).
 */
export function mayApplyInboundChatMutation(session: ChatSession | null | undefined): boolean {
    return !isChatFrozen(session);
}

/** Session patch when a Blocked / Unmatched system line arrives on an Active thread. */
export function closingSystemSessionPatch(
    session: ChatSession,
    systemEvent: string,
): ChatSession {
    if (systemEvent === 'Unmatched') {
        return {
            ...session,
            status: 'Ended',
            unmatched: true,
            unmatched_at: session.unmatched_at ?? new Date().toISOString(),
        };
    }

    if (systemEvent === 'Blocked') {
        return {
            ...session,
            status: 'Ended',
            block_status: {
                ...session.block_status,
                is_blocked_by_them: true,
            },
        };
    }

    return {
        ...session,
        status: 'Ended',
    };
}

/**
 * Patch an open session from `.ChatInboxUpdated` (contract 5.19.1).
 *
 * Freeze only on authoritative signals: inbox `status === 'Ended'` or `unmatched`.
 * Never treat denorm `is_active === false` as Ended — that column is stale for live chats.
 * When inbox reports `status: Active`, clear a falsely local Ended only if the thread is
 * not frozen for block / unmatched / partner-deleted.
 */
export function sessionPatchFromInboxItem(
    previous: ChatSession | undefined,
    item: ChatInboxItem,
): ChatSession | null {
    const sessionId = Number(item?.session_id);
    if (!sessionId) {
        return null;
    }

    const unmatched = Boolean(item.unmatched);
    const inboxStatus = item.status;
    const shouldFreeze = inboxStatus === 'Ended' || unmatched;
    const shouldUnfreeze =
        inboxStatus === 'Active'
        && previous?.status === 'Ended'
        && !previous.unmatched
        && !previous.block_status?.is_blocked_by_me
        && !previous.block_status?.is_blocked_by_them
        && previous.partner?.account_status !== 'Deleted';

    if (!shouldFreeze && !shouldUnfreeze) {
        return null;
    }

    return {
        id: sessionId,
        ...(previous ?? {}),
        status: shouldFreeze ? 'Ended' : 'Active',
        unmatched: unmatched || previous?.unmatched,
        unmatched_at: item.unmatched_at ?? previous?.unmatched_at ?? null,
        ended_at: shouldFreeze
            ? (item.ended_at ?? previous?.ended_at ?? null)
            : null,
        partner: item.partner ?? previous?.partner,
        product_line: item.product_line ?? previous?.product_line,
        matched_via_like: item.matched_via_like ?? previous?.matched_via_like,
        block_status: previous?.block_status,
    };
}
