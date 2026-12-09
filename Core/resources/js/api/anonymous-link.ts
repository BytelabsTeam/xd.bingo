import { api } from '@/lib/api-client';
import type {
    AnonymousBlock,
    AnonymousLinkMessage,
    AnonymousLinkMyLink,
    AnonymousLinkSendResult,
    AnonymousLinkSession,
    AnonymousLinkTarget,
    MessageContentType,
} from '@/types/api';

function normalizeList<T>(response: T[] | { data: T[] }): T[] {
    return Array.isArray(response) ? response : response.data;
}

export const anonymousLinkApi = {
    myLink: (regenerate = false) =>
        api.get<AnonymousLinkMyLink>('/anonymous-link/my-link', { regenerate: regenerate ? 1 : undefined }),

    resolve: (slug: string) =>
        api.get<AnonymousLinkTarget>('/anonymous-link/resolve', { slug }),

    send: (data: {
        slug: string;
        content_type: MessageContentType;
        body?: string | null;
        media_ref?: string | null;
        guest_sender_token?: string | null;
    }) => api.post<AnonymousLinkSendResult>('/anonymous-link/send', data),

    inbox: async () =>
        normalizeList(
            await api.get<AnonymousLinkSession[] | { data: AnonymousLinkSession[] }>(
                '/anonymous-link/inbox',
            ),
        ),

    outbox: async () =>
        normalizeList(
            await api.get<AnonymousLinkSession[] | { data: AnonymousLinkSession[] }>(
                '/anonymous-link/outbox',
            ),
        ),

    thread: (threadId: number, guestSenderToken?: string | null) =>
        api.get<AnonymousLinkSession>(`/anonymous-link/threads/${threadId}`, {
            guest_sender_token: guestSenderToken ?? undefined,
        }),

    viewMessage: (messageId: number) =>
        api.post<AnonymousLinkMessage>(`/anonymous-link/messages/${messageId}/view`),

    like: (messageId: number) =>
        api.post<AnonymousLinkMessage>(`/anonymous-link/messages/${messageId}/like`),

    reply: (
        threadId: number,
        data: {
            content_type: MessageContentType;
            body?: string | null;
            media_ref?: string | null;
            guest_sender_token?: string | null;
        },
    ) => api.post<AnonymousLinkMessage>(`/anonymous-link/threads/${threadId}/reply`, data),

    block: (data: { blocked_user_id?: number; guest_sender_token?: string }) =>
        api.post<{ message: string }>('/anonymous-link/blocks', data),

    listBlocked: async () =>
        normalizeList(
            await api.get<AnonymousBlock[] | { data: AnonymousBlock[] }>('/anonymous-link/blocks'),
        ),

    unblock: (senderKey: string) =>
        api.delete<{ message: string }>(`/anonymous-link/blocks/${senderKey}`),
};
