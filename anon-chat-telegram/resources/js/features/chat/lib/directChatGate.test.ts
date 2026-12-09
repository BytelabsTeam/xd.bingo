import { describe, expect, it } from 'vitest';
import {
    canComposeInSession,
    normalizeDirectChatGate,
    showDirectChatAcceptPrompt,
    showDirectChatResendCta,
} from './directChatGate';
import type { ChatSession } from '../types';

describe('normalizeDirectChatGate', () => {
    it('returns null for missing or invalid payloads', () => {
        expect(normalizeDirectChatGate(null)).toBeNull();
        expect(normalizeDirectChatGate(undefined)).toBeNull();
        expect(normalizeDirectChatGate({ status: 'weird' })).toBeNull();
    });

    it('normalizes a valid gate object', () => {
        expect(
            normalizeDirectChatGate({
                status: 'pending',
                initiator_id: '9',
                viewer_is_initiator: true,
                can_compose: false,
                show_resend_cta: true,
                show_accept_prompt: false,
            }),
        ).toEqual({
            status: 'pending',
            initiator_id: 9,
            viewer_is_initiator: true,
            can_compose: false,
            show_resend_cta: true,
            show_accept_prompt: false,
        });
    });
});

describe('canComposeInSession', () => {
    it('returns false when session is missing or ended', () => {
        expect(canComposeInSession(null)).toBe(false);
        expect(canComposeInSession({ id: 1, status: 'Ended' })).toBe(false);
        expect(canComposeInSession({ id: 1, unmatched: true, status: 'Active' })).toBe(false);
    });

    it('trusts gate.can_compose when gate is present', () => {
        const pending: ChatSession = {
            id: 1,
            status: 'Active',
            direct_chat_gate: {
                status: 'pending',
                viewer_is_initiator: true,
                can_compose: false,
                show_resend_cta: true,
                show_accept_prompt: false,
            },
        };
        expect(canComposeInSession(pending)).toBe(false);

        const accepted: ChatSession = {
            ...pending,
            direct_chat_gate: {
                status: 'accepted',
                viewer_is_initiator: true,
                can_compose: true,
                show_resend_cta: false,
                show_accept_prompt: false,
            },
        };
        expect(canComposeInSession(accepted)).toBe(true);
    });

    it('falls back to Active when no gate', () => {
        expect(canComposeInSession({ id: 1, status: 'Active' })).toBe(true);
    });
});

describe('showDirectChatAcceptPrompt / showDirectChatResendCta', () => {
    it('reads viewer-relative flags', () => {
        const recipient: ChatSession = {
            id: 2,
            status: 'Active',
            direct_chat_gate: {
                status: 'pending',
                viewer_is_initiator: false,
                can_compose: false,
                show_resend_cta: false,
                show_accept_prompt: true,
            },
        };
        expect(showDirectChatAcceptPrompt(recipient)).toBe(true);
        expect(showDirectChatResendCta(recipient)).toBe(false);

        const initiator: ChatSession = {
            ...recipient,
            direct_chat_gate: {
                status: 'pending',
                viewer_is_initiator: true,
                can_compose: false,
                show_resend_cta: true,
                show_accept_prompt: false,
            },
        };
        expect(showDirectChatAcceptPrompt(initiator)).toBe(false);
        expect(showDirectChatResendCta(initiator)).toBe(true);
    });
});
