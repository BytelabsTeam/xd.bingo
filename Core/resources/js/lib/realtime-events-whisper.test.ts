import { QueryClient } from '@tanstack/react-query';
import { describe, expect, it } from 'vitest';
import { handleInboundSendMessageWhisper } from '@/lib/realtime-events';
import type { ChatMessage, ChatSession } from '@/types/api';

describe('handleInboundSendMessageWhisper', () => {
    it('shows partner message immediately from whisper echo', () => {
        const queryClient = new QueryClient();
        queryClient.setQueryData<ChatSession>(['chat-session', 1], {
            id: 1,
            status: 'Active',
            partner: { id: 5, display_name: 'Partner', visibility: 'Revealed' },
        } as ChatSession);

        handleInboundSendMessageWhisper(
            queryClient,
            1,
            {
                content_type: 'Text',
                body: 'hello',
                client_message_id: 'aaaaaaaa-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
            },
            1,
        );

        const live = queryClient.getQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] }>([
            'chat-messages-live',
            1,
        ]);

        expect(live?.messages).toHaveLength(1);
        expect(live?.messages[0].body).toBe('hello');
        expect(live?.messages[0].sender_id).toBe(5);
        expect(live?.messages[0].client_message_id).toBe('aaaaaaaa-bbbb-bbbb-bbbb-bbbbbbbbbbbb');
        expect(live?.messages[0].id).toBeLessThan(0);
    });

    it('ignores own outbound whisper echo', () => {
        const queryClient = new QueryClient();
        queryClient.setQueryData<ChatSession>(['chat-session', 1], {
            id: 1,
            status: 'Active',
            partner: { id: 5, display_name: 'Partner', visibility: 'Revealed' },
        } as ChatSession);
        queryClient.setQueryData(['chat-messages-live', 1], {
            messages: [],
            sent: [{ client_message_id: 'own-id', session_id: 1 } as never],
        });

        handleInboundSendMessageWhisper(
            queryClient,
            1,
            {
                content_type: 'Text',
                body: 'mine',
                client_message_id: 'own-id',
            },
            1,
        );

        const live = queryClient.getQueryData<{ messages: ChatMessage[] }>(['chat-messages-live', 1]);
        expect(live?.messages ?? []).toHaveLength(0);
    });
});
