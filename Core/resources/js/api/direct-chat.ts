import { api } from '@/lib/api-client';
import type { ChatMessageAccepted, ChatSession, MediaKind, MessageContentType } from '@/types/api';

export interface SendDirectChatMessagePayload {
    target_user_id: number;
    content_type: MessageContentType;
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
    reply_to_message_id?: number | null;
}

export const directChatApi = {
    sendMessage: (payload: SendDirectChatMessagePayload) =>
        api.post<ChatMessageAccepted>('/direct-chat/messages', payload),
    accept: (sessionId: number) =>
        api.post<ChatSession>(`/direct-chat/sessions/${sessionId}/accept`),
    reject: (sessionId: number) =>
        api.post<ChatSession>(`/direct-chat/sessions/${sessionId}/reject`),
};
