import { api, apiRequestWithStatus } from '@/lib/api-client';
import {
    createRequestId,
    settleFetchSuccess,
    waitForFetchResponse,
} from '@/lib/realtime-fetch';
import type {
    AiMatchList,
    AiMatchListAccepted,
    AiMatchListMeta,
    AiMatchUnlockResult,
    PublicProfile,
} from '@/types/api';

const LIST_WAIT_MS = 120_000;

/** Correlated waiters for .AiMatchListUpdated (settled from RealtimeProvider). */
const aiMatchWaiters = new Set<string>();

export function registerAiMatchListWaiter(): string {
    const requestId = createRequestId();
    aiMatchWaiters.add(requestId);

    return requestId;
}

export function settleAiMatchListUpdated(payload: AiMatchList): void {
    for (const requestId of aiMatchWaiters) {
        settleFetchSuccess(requestId, payload);
    }
    aiMatchWaiters.clear();
}

async function fetchListUntilReady(): Promise<AiMatchList> {
    const { status, data } = await apiRequestWithStatus<AiMatchList | AiMatchListAccepted>(
        '/ai-match/list',
        { method: 'GET' },
    );

    if (status === 200) {
        return data as AiMatchList;
    }

    if (status === 202) {
        const requestId = registerAiMatchListWaiter();
        try {
            return await waitForFetchResponse<AiMatchList>(requestId, LIST_WAIT_MS);
        } catch (error) {
            aiMatchWaiters.delete(requestId);
            throw error;
        }
    }

    throw new Error(`Unexpected AI Match list status: ${status}`);
}

export const aiMatchApi = {
    meta: () => api.get<AiMatchListMeta>('/ai-match/meta'),

    list: fetchListUntilReady,

    getProfile: (userId: number) => api.get<PublicProfile>(`/ai-match/profile/${userId}`),

    unlock: (candidateUserId: number) =>
        api.post<AiMatchUnlockResult>('/ai-match/unlock', { candidate_user_id: candidateUserId }),
};

function listCacheTtlMs(expiresAt: string | undefined): number {
    if (!expiresAt) {
        return 0;
    }

    return Math.max(0, new Date(expiresAt).getTime() - Date.now());
}

export function aiMatchListQueryOptions() {
    return {
        queryKey: ['ai-match-list'] as const,
        queryFn: fetchListUntilReady,
        staleTime: (query: { state: { data?: AiMatchList } }) =>
            listCacheTtlMs(query.state.data?.expires_at),
        gcTime: (query: { state: { data?: AiMatchList } }) =>
            listCacheTtlMs(query.state.data?.expires_at),
    };
}
