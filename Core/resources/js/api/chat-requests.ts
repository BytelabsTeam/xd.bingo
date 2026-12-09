import { api } from '@/lib/api-client';
import type { ChatRequest, ChatRequestsPendingResponse } from '@/types/api';

function normalizeList(response: ChatRequest[] | { data: ChatRequest[] }): ChatRequest[] {
    return Array.isArray(response) ? response : response.data;
}

export const chatRequestsApi = {
    send: (targetUserId: number) =>
        api.post<ChatRequest>('/chat-requests', { target_user_id: targetUserId }),

    incoming: async () => normalizeList(await api.get<ChatRequest[] | { data: ChatRequest[] }>('/chat-requests/incoming')),

    outgoing: async () => normalizeList(await api.get<ChatRequest[] | { data: ChatRequest[] }>('/chat-requests/outgoing')),

    pending: () => api.get<ChatRequestsPendingResponse>('/chat-requests/pending'),

    get: (id: number) => api.get<ChatRequest>(`/chat-requests/${id}`),

    accept: (id: number) => api.post<ChatRequest>(`/chat-requests/${id}/accept`),

    reject: (id: number) => api.post<ChatRequest>(`/chat-requests/${id}/reject`),

    cancel: (id: number) => api.post<ChatRequest>(`/chat-requests/${id}/cancel`),
};
