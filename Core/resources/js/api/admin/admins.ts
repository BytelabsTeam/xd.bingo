import { api } from '@/lib/api-client';
import type { AdminAdmin, PaginatedAdminAdmins, RevokeAdminResponse } from '@/types/admin';

export const adminAdminsApi = {
    list: (params?: { q?: string; per_page?: number; page?: number }) =>
        api.get<PaginatedAdminAdmins>('/admin/admins', params),

    grant: (userId: number) =>
        api.post<AdminAdmin>('/admin/admins', { user_id: userId }),

    revoke: (userId: number) =>
        api.delete<RevokeAdminResponse>(`/admin/admins/${userId}`),
};

export type { AdminAdmin };
