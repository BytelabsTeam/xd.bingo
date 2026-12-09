import type { ChatSession, DirectChatGate } from '../types';

/** Normalize Core `direct_chat_gate` (or omit when absent / wrong shape). */
export function normalizeDirectChatGate(raw: unknown): DirectChatGate | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const g = raw as Record<string, unknown>;
    const status = g.status;
    if (status !== 'pending' && status !== 'accepted' && status !== 'rejected') {
        return null;
    }
    return {
        status,
        initiator_id: g.initiator_id != null ? Number(g.initiator_id) : null,
        viewer_is_initiator: Boolean(g.viewer_is_initiator),
        can_compose: Boolean(g.can_compose),
        show_resend_cta: Boolean(g.show_resend_cta),
        show_accept_prompt: Boolean(g.show_accept_prompt),
    };
}

/**
 * Whether the normal composer / WS send is allowed.
 * When gate is present, trust `can_compose`; otherwise fall back to Active session.
 */
export function canComposeInSession(session: ChatSession | null | undefined): boolean {
    if (!session) {
        return false;
    }
    if (session.status === 'Ended' || session.unmatched) {
        return false;
    }
    const gate = session.direct_chat_gate;
    if (gate) {
        return Boolean(gate.can_compose);
    }
    return session.status !== 'Ended';
}

export function showDirectChatAcceptPrompt(session: ChatSession | null | undefined): boolean {
    return Boolean(session?.direct_chat_gate?.show_accept_prompt);
}

export function showDirectChatResendCta(session: ChatSession | null | undefined): boolean {
    return Boolean(session?.direct_chat_gate?.show_resend_cta);
}
