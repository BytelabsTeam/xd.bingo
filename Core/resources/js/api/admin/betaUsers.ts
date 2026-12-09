import { api } from '@/lib/api-client';
import type { AdminBetaUser, PaginatedAdminBetaUsers, SyncBetaUsersResponse } from '@/types/admin';

export const adminBetaUsersApi = {
    list: (params: { q?: string; page?: number; per_page?: number } = {}) =>
        api.get<PaginatedAdminBetaUsers>('/admin/beta-users', params),

    sync: (userIds: number[]) =>
        api.put<SyncBetaUsersResponse>('/admin/beta-users', { user_ids: userIds }),
};

export type { AdminBetaUser };
