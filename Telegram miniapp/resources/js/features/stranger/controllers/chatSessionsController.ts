import { apiDelete, apiGet, apiPost } from '@/platform/api/client';
import { mapChatSession, mapChatSessionsResponse } from '@/platform/api/coreMappers';
import type { ChatSessionItem } from '@/platform/api/types';
import { CHAT_SESSIONS_PER_PAGE } from '../helpers';
import { useStrangerStore } from '../state/strangerStore';

export async function loadChatSessionsPage(append = false): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.chatSessionsLoading) {
        return;
    }
    if (append && store.chatSessionsCurrentPage >= store.chatSessionsLastPage) {
        return;
    }

    store.setChatSessionsLoading(true);
    const targetPage = append ? store.chatSessionsCurrentPage + 1 : 1;

    try {
        const raw = await apiGet<unknown>(
            `/chat/sessions?page=${targetPage}&per_page=${CHAT_SESSIONS_PER_PAGE}`,
        );
        const data = mapChatSessionsResponse(raw);
        const list = data.sessions || [];
        const meta = data.meta || {};

        store.setChatSessions(list, append);
        store.setChatSessionsPagination(
            meta.current_page || targetPage,
            meta.last_page || 1,
            meta.total || list.length,
        );
    } finally {
        store.setChatSessionsLoading(false);
    }
}

export async function pinChatSession(sessionId: number): Promise<void> {
    const store = useStrangerStore.getState();
    const raw = await apiPost<Record<string, unknown>>(`/chat/sessions/${sessionId}/pin`);
    const sessionRaw = (raw.session && typeof raw.session === 'object'
        ? raw.session
        : raw) as Record<string, unknown>;
    if (sessionRaw && (sessionRaw.session_id != null || sessionRaw.id != null)) {
        store.updateChatSession(mapChatSession(sessionRaw));
    } else {
        store.updateChatSession({ session_id: sessionId, is_pinned: true });
    }
    store.reorderChatSessions();
}

export async function unpinChatSession(sessionId: number): Promise<void> {
    const store = useStrangerStore.getState();
    await apiDelete(`/chat/sessions/${sessionId}/pin`);
    store.updateChatSession({ session_id: sessionId, is_pinned: false });
    store.reorderChatSessions();
}

export async function toggleChatSessionPin(session: ChatSessionItem): Promise<void> {
    if (session.is_pinned) {
        await unpinChatSession(session.session_id);
        return;
    }
    await pinChatSession(session.session_id);
}
