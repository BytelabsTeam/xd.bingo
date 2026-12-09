import { api } from '@/lib/api-client';
import type { BlockMemberRequest, BlockedMember } from '@/types/api';

function normalizeList<T>(response: T[] | { data: T[] }): T[] {
    return Array.isArray(response) ? response : response.data;
}

export const safetyApi = {
    block: (data: BlockMemberRequest) =>
        api.post<{ message: string }>('/safety/blocks', data),

    list: async () =>
        normalizeList(await api.get<BlockedMember[] | { data: BlockedMember[] }>('/safety/blocks')),

    unblock: (userId: number) => api.delete<{ message: string }>(`/safety/blocks/${userId}`),
};
