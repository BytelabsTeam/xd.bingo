import { api } from '@/lib/api-client';
import type { ChatSession } from '@/types/api';

export interface SupportInboxItem {
    session_id: number;
    member: {
        id: number;
        display_name: string | null;
        verification_status: string | null;
    } | null;
    last_message_at: string | null;
    last_message_preview: string | null;
    unread_count: number;
    pinned_at: string | null;
}

export interface PaginatedSupportInbox {
    data: SupportInboxItem[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
}

export const supportApi = {
    session: () => api.get<ChatSession>('/support/session'),

    sendMessage: (body: {
        content_type: string;
        body?: string | null;
        media_ref?: string | null;
        media_kind?: string | null;
        reply_to_message_id?: number | null;
        client_message_id?: string | null;
    }) => api.post<import('@/types/api').ChatMessage>('/support/messages', body),

    listSessions: (params?: { per_page?: number }) =>
        api.get<PaginatedSupportInbox>('/support/sessions', params),
};
