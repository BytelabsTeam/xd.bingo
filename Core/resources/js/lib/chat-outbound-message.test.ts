import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/lib/chat-message-store', () => ({
    writeOutbox: vi.fn().mockResolvedValue(undefined),
    removeOutbox: vi.fn().mockResolvedValue(undefined),
}));

import {
    acknowledgeSentInList,
    buildPendingTextMessage,
    chatMessageFromPersistedPayload,
    deliverOutboundMessage,
    effectiveSendStatus,
    isOutboundDeliveryInFlight,
} from '@/lib/chat-outbound-message';
import {
    resolveChatMessagePersisted,
    waitForChatMessagePersisted,
} from '@/lib/chat-persist-waiters';
import type { ChatMessage } from '@/types/api';

describe('buildPendingTextMessage', () => {
    it('assigns negative temp id and pending status', () => {
        const { clientMessageId, message } = buildPendingTextMessage({
            sessionId: 1,
            senderId: 2,
            body: 'hi',
            allMessages: [],
        });
        expect(clientMessageId).toBeTruthy();
        expect(message.id).toBeLessThan(0);
        expect(message.send_status).toBe('pending');
        expect(message.client_message_id).toBe(clientMessageId);
    });
});

describe('effectiveSendStatus', () => {
    it('returns pending/failed when set', () => {
        const pending: ChatMessage = {
            id: -1,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'x',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            send_status: 'pending',
        };
        expect(effectiveSendStatus(pending)).toBe('pending');
    });
});

describe('chatMessageFromPersistedPayload', () => {
    it('binds server id and reply metadata from persist payload', () => {
        const local: ChatMessage = {
            id: -3,
            session_id: 1,
            sender_id: 2,
            content_type: 'Text',
            body: 'hello',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'cid-1',
            send_status: 'pending',
        };

        const merged = chatMessageFromPersistedPayload(local, {
            client_message_id: 'cid-1',
            id: 42,
            session_id: 1,
            reply_to_message_id: 7,
            reply_to: {
                id: 7,
                sender_id: 3,
                content_type: 'Text',
                body: 'parent',
                media_ref: null,
                media_kind: null,
            },
            created_at: '2026-01-01T00:00:01Z',
        });

        expect(merged.id).toBe(42);
        expect(merged.reply_to_message_id).toBe(7);
        expect(merged.reply_to?.body).toBe('parent');
    });

    it('applies body and content fields from enriched persist payload (contract 5.17.0)', () => {
        const local: ChatMessage = {
            id: -4,
            session_id: 1,
            sender_id: 0,
            content_type: 'Text',
            body: null,
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'cid-enrich',
            send_status: 'sent',
        };

        const merged = chatMessageFromPersistedPayload(local, {
            client_message_id: 'cid-enrich',
            id: 99,
            session_id: 1,
            sender_id: 8,
            content_type: 'Media',
            body: 'caption',
            media_ref: 'chat_media/abc',
            media_kind: 'Image',
            media_view_mode: 'Normal',
            media_view_duration_seconds: null,
            created_at: '2026-01-01T00:00:02Z',
        });

        expect(merged.id).toBe(99);
        expect(merged.sender_id).toBe(8);
        expect(merged.content_type).toBe('Media');
        expect(merged.body).toBe('caption');
        expect(merged.media_ref).toBe('chat_media/abc');
        expect(merged.media_kind).toBe('Image');
        expect(merged.media_view_mode).toBe('Normal');
    });

    it('keeps local body when persist payload omits body', () => {
        const local: ChatMessage = {
            id: -5,
            session_id: 1,
            sender_id: 2,
            content_type: 'Text',
            body: 'kept locally',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'cid-keep',
        };

        const merged = chatMessageFromPersistedPayload(local, {
            client_message_id: 'cid-keep',
            id: 50,
            session_id: 1,
        });

        expect(merged.body).toBe('kept locally');
        expect(merged.sender_id).toBe(2);
        expect(merged.content_type).toBe('Text');
    });
});

describe('acknowledgeSentInList', () => {
    it('preserves local temp id and created_at when ephemeral WS echo has id null', () => {
        const local: ChatMessage = {
            id: -1,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'hello',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'cid-ephemeral',
            send_status: 'pending',
        };

        const merged = acknowledgeSentInList([local], {
            id: null,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'hello',
            media_ref: null,
            system_event: null,
            client_message_id: 'cid-ephemeral',
        } as ChatMessage);

        expect(merged).toHaveLength(1);
        expect(merged[0].id).toBe(-1);
        expect(merged[0].created_at).toBe('2026-01-01T00:00:00Z');
        expect(merged[0].send_status).toBe('sent');
    });

    it('assigns a stable temp id when only the ephemeral echo is present', () => {
        const merged = acknowledgeSentInList([], {
            id: null,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'hello',
            media_ref: null,
            system_event: null,
            client_message_id: 'cid-only-echo',
        } as ChatMessage);

        expect(merged).toHaveLength(1);
        expect(merged[0].id).toBeLessThan(0);
        expect(merged[0].created_at).toBeTruthy();
        expect(merged[0].send_status).toBe('sent');
    });
});

describe('deliverOutboundMessage', () => {
    afterEach(() => {
        vi.useRealTimers();
    });

    it('acknowledges sent immediately after accept, then binds on persist', async () => {
        const bindServerMessage = vi.fn();
        const acknowledgeSent = vi.fn();
        const localMessage: ChatMessage = {
            id: -1,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'ok',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'sent-before-persist',
            send_status: 'pending',
        };

        const delivery = deliverOutboundMessage({
            clientMessageId: 'sent-before-persist',
            wsConnected: true,
            localMessage,
            bindServerMessage,
            acknowledgeSent,
            markFailed: vi.fn(),
            accept: async () => undefined,
        });

        await Promise.resolve();
        await Promise.resolve();

        expect(acknowledgeSent).toHaveBeenCalledWith(localMessage, 'sent-before-persist');
        expect(bindServerMessage).not.toHaveBeenCalled();

        resolveChatMessagePersisted({
            client_message_id: 'sent-before-persist',
            id: 99,
            session_id: 1,
            reply_to_message_id: null,
            reply_to: null,
            created_at: '2026-01-01T00:00:01Z',
        });

        await delivery;

        expect(bindServerMessage).toHaveBeenCalledWith(
            'sent-before-persist',
            expect.objectContaining({ id: 99, client_message_id: 'sent-before-persist' }),
        );
        expect(acknowledgeSent).toHaveBeenCalledTimes(1);
    });

    it('does not mark failed on persist timeout after accept', async () => {
        vi.useFakeTimers();

        const markFailed = vi.fn();
        const localMessage: ChatMessage = {
            id: -1,
            session_id: 1,
            sender_id: 1,
            content_type: 'Text',
            body: 'ok',
            media_ref: null,
            system_event: null,
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: 'timeout-after-accept',
            send_status: 'pending',
        };

        const delivery = deliverOutboundMessage({
            clientMessageId: 'timeout-after-accept',
            wsConnected: true,
            localMessage,
            bindServerMessage: vi.fn(),
            acknowledgeSent: vi.fn(),
            markFailed,
            accept: async () => undefined,
        });

        await Promise.resolve();
        await vi.advanceTimersByTimeAsync(16_000);
        await delivery;

        expect(markFailed).not.toHaveBeenCalled();
    });

    it('marks failed when accept fails', async () => {
        const markFailed = vi.fn();
        await deliverOutboundMessage({
            clientMessageId: 'send-error-cid',
            wsConnected: true,
            bindServerMessage: vi.fn(),
            acknowledgeSent: vi.fn(),
            markFailed,
            accept: async () => {
                throw new Error('network');
            },
        });
        expect(markFailed).toHaveBeenCalledWith('send-error-cid');
    });

    it('ignores duplicate concurrent delivery for the same client message id', async () => {
        const accept = vi.fn().mockImplementation(async () => undefined);

        const first = deliverOutboundMessage({
            clientMessageId: 'dup-cid',
            wsConnected: true,
            bindServerMessage: vi.fn(),
            acknowledgeSent: vi.fn(),
            markFailed: vi.fn(),
            accept,
        });
        expect(isOutboundDeliveryInFlight('dup-cid')).toBe(true);

        await deliverOutboundMessage({
            clientMessageId: 'dup-cid',
            wsConnected: true,
            bindServerMessage: vi.fn(),
            acknowledgeSent: vi.fn(),
            markFailed: vi.fn(),
            accept,
        });

        await Promise.resolve();

        resolveChatMessagePersisted({
            client_message_id: 'dup-cid',
            id: 99,
            session_id: 1,
            reply_to_message_id: null,
            reply_to: null,
            created_at: '2026-01-01T00:00:01Z',
        });

        await first;
        expect(accept).toHaveBeenCalledTimes(1);
    });
});

describe('waitForChatMessagePersisted', () => {
    it('resolves when persist payload arrives', async () => {
        const promise = waitForChatMessagePersisted('wait-cid', 5_000);

        resolveChatMessagePersisted({
            client_message_id: 'wait-cid',
            id: 10,
            session_id: 2,
            reply_to_message_id: null,
            reply_to: null,
            created_at: '2026-01-01T00:00:02Z',
        });

        await expect(promise).resolves.toMatchObject({ id: 10 });
    });
});
