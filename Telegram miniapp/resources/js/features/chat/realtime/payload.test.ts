import { describe, expect, it } from 'vitest';
import { matchesConfirmedContent, mergeMessagesById, rebindPersistedMessage } from '../lib/messages';
import { resolveClientCommands, sessionChannelName, toWhisperEvent } from '../realtime/commands';
import { normalizeRealtimeMessage } from '../realtime/payload';
import type { ChatMessage, RealtimeConfig } from '../types';

describe('normalizeRealtimeMessage', () => {
    it('preserves reactions when lean v2 payload sends an empty array', () => {
        const existing: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'hi',
            created_at: '2026-06-01T00:00:00Z',
            reactions: [{ emoji: '👍', count: 1, reacted: true }],
        };

        const normalized = normalizeRealtimeMessage(
            {
                realtime_payload_version: 2,
                id: 10,
                session_id: 7,
                sender_id: 2,
                content_type: 'Text',
                body: 'hi',
                reactions: [],
                created_at: '2026-06-01T00:00:00Z',
            },
            existing,
        );

        expect(normalized.reactions).toEqual(existing.reactions);
    });

    it('reads body from nested data (client-send-message wire shape)', () => {
        const normalized = normalizeRealtimeMessage({
            event: 'client-send-message',
            data: {
                id: null,
                session_id: 7,
                sender_id: 2,
                content_type: 'Text',
                body: 'reply text',
                client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                created_at: '2026-06-01T00:00:00Z',
            },
        });

        expect(normalized.body).toBe('reply text');
        expect(normalized.client_message_id).toBe('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');
    });

    it('does not wipe an existing body when a lean event omits text', () => {
        const existing: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'kept',
            created_at: '2026-06-01T00:00:00Z',
            client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        };

        const normalized = normalizeRealtimeMessage(
            {
                realtime_payload_version: 2,
                id: null,
                session_id: 7,
                sender_id: 2,
                content_type: 'Text',
                body: null,
                client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                created_at: '2026-06-01T00:00:00Z',
            },
            existing,
        );

        expect(normalized.body).toBe('kept');
    });

    it('keeps newer edited body over stale unedited payload text', () => {
        const existing: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'edited text',
            created_at: '2026-06-01T00:00:00Z',
            edited_at: '2026-06-01T01:00:00Z',
            is_edited: true,
        };

        const normalized = normalizeRealtimeMessage(
            {
                id: 10,
                session_id: 7,
                sender_id: 2,
                content_type: 'Text',
                body: 'old text',
                created_at: '2026-06-01T00:00:00Z',
            },
            existing,
        );

        expect(normalized.body).toBe('edited text');
        expect(normalized.is_edited).toBe(true);
        expect(normalized.edited_at).toBe('2026-06-01T01:00:00Z');
    });

    it('takes newer edited_at payload body over older local edit', () => {
        const existing: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'first edit',
            created_at: '2026-06-01T00:00:00Z',
            edited_at: '2026-06-01T01:00:00Z',
            is_edited: true,
        };

        const normalized = normalizeRealtimeMessage(
            {
                id: 10,
                session_id: 7,
                sender_id: 2,
                content_type: 'Text',
                body: 'second edit',
                created_at: '2026-06-01T00:00:00Z',
                edited_at: '2026-06-01T02:00:00Z',
                is_edited: true,
            },
            existing,
        );

        expect(normalized.body).toBe('second edit');
        expect(normalized.edited_at).toBe('2026-06-01T02:00:00Z');
    });

    it('accepts ephemeral payloads with null id (contract 2.13)', () => {
        const normalized = normalizeRealtimeMessage({
            realtime_payload_version: 2,
            id: null,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'ephemeral',
            client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            created_at: '2026-06-01T00:00:00Z',
        });

        expect(normalized.id).toBeNull();
        expect(normalized.client_message_id).toBe('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');
    });

    it('accepts legacy payloads without realtime_payload_version', () => {
        const normalized = normalizeRealtimeMessage({
            id: 3,
            session_id: 1,
            sender_id: 5,
            content_type: 'Text',
            body: 'legacy',
            reactions: [{ emoji: '❤️', count: 2 }],
            created_at: '2026-06-01T00:00:00Z',
        });

        expect(normalized.reactions).toEqual([{ emoji: '❤️', count: 2 }]);
    });

    it('accepts incoming expired media_state instead of preserving stale state', () => {
        const existing: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 2,
            content_type: 'Media',
            media_kind: 'Image',
            media_ref: 'ref-1',
            media_state: 'available',
            created_at: '2026-06-01T00:00:00Z',
        };

        const normalized = normalizeRealtimeMessage(
            {
                realtime_payload_version: 2,
                id: 10,
                session_id: 7,
                sender_id: 2,
                content_type: 'Media',
                media_ref: 'ref-1',
                media_state: 'expired',
                created_at: '2026-06-01T00:00:00Z',
            },
            existing,
        );

        expect(normalized.media_state).toBe('expired');
    });

    it('still preserves non-expired media_state on lean v2 when incoming is absent', () => {
        const existing: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 2,
            content_type: 'Media',
            media_kind: 'Image',
            media_ref: 'ref-1',
            media_state: 'available',
            created_at: '2026-06-01T00:00:00Z',
        };

        const normalized = normalizeRealtimeMessage(
            {
                realtime_payload_version: 2,
                id: 10,
                session_id: 7,
                sender_id: 2,
                content_type: 'Media',
                media_ref: 'ref-1',
                created_at: '2026-06-01T00:00:00Z',
            },
            existing,
        );

        expect(normalized.media_state).toBe('available');
    });
});

describe('mergeMessagesById', () => {
    it('reconciles optimistic locals via client_message_id from WS ack', () => {
        const cid = '11111111-1111-4111-8111-111111111111';
        const local: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'pending',
            created_at: '2026-06-01T00:00:00Z',
            client_message_id: cid,
            _local: true,
            _sendState: 'pending',
        };
        const ack: ChatMessage = {
            id: 99,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'pending',
            created_at: '2026-06-01T00:00:01Z',
            client_message_id: cid,
        };

        const merged = mergeMessagesById([local], [ack]);
        expect(merged).toHaveLength(1);
        expect(merged[0].id).toBe(99);
        expect(merged[0]._local).toBe(false);
    });

    it('prefers list client_message_id over content heuristic (contract 5.7.0)', () => {
        const cid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        const local: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'pending',
            // Far ahead of the list row so content/time matching would fail.
            created_at: '2026-06-01T12:00:00Z',
            client_message_id: cid,
            _local: true,
            _sendState: 'pending',
        };
        const listRow: ChatMessage = {
            id: 55,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'pending',
            created_at: '2026-01-01T00:00:00Z',
            client_message_id: cid,
        };

        expect(matchesConfirmedContent(local, listRow)).toBe(false);

        const merged = mergeMessagesById([local], [listRow]);
        expect(merged).toHaveLength(1);
        expect(merged[0].id).toBe(55);
        expect(merged[0].client_message_id).toBe(cid);
        expect(merged[0]._local).toBe(false);
        expect(merged[0]._sendState).toBe('sent');
    });

    it('keeps ephemeral rows when merging an entry window', () => {
        const cid = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        const ephemeral: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'live',
            created_at: '2026-06-01T00:01:00Z',
            client_message_id: cid,
        };
        const windowRow: ChatMessage = {
            id: 10,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'history',
            created_at: '2026-06-01T00:00:00Z',
        };

        const merged = mergeMessagesById([ephemeral], [windowRow]);
        expect(merged.map((m) => m.id ?? m.client_message_id)).toEqual([10, cid]);
    });

    it('drops content-matched ephemeral when entry window has the same message without client_message_id', () => {
        const cid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        const ephemeral: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'سلام! حالت چطوره؟',
            created_at: '2026-06-01T21:48:00Z',
            client_message_id: cid,
        };
        const windowRow: ChatMessage = {
            id: 42,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'سلام! حالت چطوره؟',
            created_at: '2026-06-01T21:48:02Z',
        };

        const merged = mergeMessagesById([ephemeral], [windowRow]);
        expect(merged).toHaveLength(1);
        expect(merged[0].id).toBe(42);
        expect(merged[0].client_message_id).toBe(cid);
    });

    it('keeps same-body ephemeral when sender differs from confirmed row', () => {
        const cid = 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee';
        const ephemeral: ChatMessage = {
            id: null,
            session_id: 7,
            sender_id: 2,
            content_type: 'Text',
            body: 'hello',
            created_at: '2026-06-01T21:48:00Z',
            client_message_id: cid,
        };
        const windowRow: ChatMessage = {
            id: 42,
            session_id: 7,
            sender_id: 1,
            content_type: 'Text',
            body: 'hello',
            created_at: '2026-06-01T21:48:02Z',
        };

        const merged = mergeMessagesById([ephemeral], [windowRow]);
        expect(merged.map((m) => m.id ?? m.client_message_id)).toEqual([42, cid]);
    });
});

describe('rebindPersistedMessage', () => {
    it('binds server id onto the matching client_message_id row', () => {
        const cid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        const existing: ChatMessage[] = [
            {
                id: null,
                session_id: 7,
                sender_id: 1,
                content_type: 'Text',
                body: 'hi',
                created_at: '2026-06-01T00:00:00Z',
                client_message_id: cid,
                _local: true,
                _sendState: 'sent',
            },
        ];

        const next = rebindPersistedMessage(existing, {
            client_message_id: cid,
            id: 55,
            session_id: 7,
            created_at: '2026-06-01T00:00:02Z',
        });

        expect(next).not.toBeNull();
        expect(next).toHaveLength(1);
        expect(next![0].id).toBe(55);
        expect(next![0].body).toBe('hi');
        expect(next![0]._local).toBe(false);
        expect(next![0]._sendState).toBe('sent');
    });

    it('merges body and content fields from enriched persist payload (contract 5.17.0)', () => {
        const cid = 'dddddddd-dddd-4ddd-8ddd-dddddddddddd';
        const existing: ChatMessage[] = [
            {
                id: null,
                session_id: 7,
                sender_id: 0,
                content_type: 'Text',
                body: null,
                created_at: '2026-06-01T00:00:00Z',
                client_message_id: cid,
            },
        ];

        const next = rebindPersistedMessage(existing, {
            client_message_id: cid,
            id: 88,
            session_id: 7,
            sender_id: 9,
            content_type: 'Text',
            body: 'from persist',
            media_ref: null,
            media_kind: null,
            media_view_mode: 'Normal',
            created_at: '2026-06-01T00:00:03Z',
        });

        expect(next).not.toBeNull();
        expect(next![0].id).toBe(88);
        expect(next![0].body).toBe('from persist');
        expect(next![0].sender_id).toBe(9);
        expect(next![0].content_type).toBe('Text');
    });

    it('returns null when no local row exists (caller must entry-sync)', () => {
        const next = rebindPersistedMessage([], {
            client_message_id: 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
            id: 90,
            session_id: 7,
            body: 'orphan',
            content_type: 'Text',
            sender_id: 3,
        });

        expect(next).toBeNull();
    });
});

describe('sessionChannelName', () => {
    it('maps Core private-session prefix to Echo private channel name', () => {
        const config: RealtimeConfig = {
            broadcaster: 'reverb',
            key: 'k',
            host: 'h',
            port: 443,
            scheme: 'https',
            auth_endpoint: 'https://example.com/auth',
            user_channel: 'user.1',
            session_channel_prefix: 'private-session.',
        };

        expect(sessionChannelName(config, 7)).toBe('session.7');
    });

    it('keeps session prefix when Core already omits private-', () => {
        expect(
            sessionChannelName(
                {
                    broadcaster: 'reverb',
                    key: 'k',
                    host: 'h',
                    port: 443,
                    scheme: 'https',
                    auth_endpoint: 'https://example.com/auth',
                    user_channel: 'user.1',
                    session_channel_prefix: 'session.',
                },
                12,
            ),
        ).toBe('session.12');
    });
});

describe('resolveClientCommands', () => {
    it('strips client- prefix so Echo can add it once', () => {
        expect(toWhisperEvent('client-send-message')).toBe('send-message');

        const config: RealtimeConfig = {
            broadcaster: 'reverb',
            key: 'k',
            host: 'h',
            port: 443,
            scheme: 'https',
            auth_endpoint: 'https://example.com/auth',
            user_channel: 'user.1',
            client_commands: [
                'client-send-message',
                'client-mark-read',
                'client-set-reaction',
                'client-remove-reaction',
                'client-typing',
                'client-presence-heartbeat',
            ],
        };

        const commands = resolveClientCommands(config);
        expect(commands.sendMessage).toBe('send-message');
        expect(commands.markRead).toBe('mark-read');
        expect(commands.typing).toBe('typing');
        expect(commands.presenceHeartbeat).toBe('presence-heartbeat');
        expect(commands.deleteMessage).toBe('delete-message');
        expect(commands.deleteChat).toBe('delete-chat');
        expect(commands.fetchDeletedMessages).toBe('fetch-deleted-messages');
        expect(commands.editMessage).toBe('edit-message');
        expect(commands.fetchEditedMessages).toBe('fetch-edited-messages');
    });

    it('resolves delete commands from Core client_commands list', () => {
        const commands = resolveClientCommands({
            broadcaster: 'reverb',
            key: 'k',
            host: 'h',
            port: 443,
            scheme: 'https',
            auth_endpoint: 'https://example.com/auth',
            user_channel: 'user.1',
            client_commands: [
                'client-delete-message',
                'client-delete-chat',
                'client-fetch-deleted-messages',
            ],
        });
        expect(commands.deleteMessage).toBe('delete-message');
        expect(commands.deleteChat).toBe('delete-chat');
        expect(commands.fetchDeletedMessages).toBe('fetch-deleted-messages');
    });

    it('resolves edit commands from Core client_commands list', () => {
        const commands = resolveClientCommands({
            broadcaster: 'reverb',
            key: 'k',
            host: 'h',
            port: 443,
            scheme: 'https',
            auth_endpoint: 'https://example.com/auth',
            user_channel: 'user.1',
            client_commands: [
                'client-edit-message',
                'client-fetch-edited-messages',
            ],
        });
        expect(commands.editMessage).toBe('edit-message');
        expect(commands.fetchEditedMessages).toBe('fetch-edited-messages');
    });
});
