import { api } from '@/lib/api-client';
import type { OwnTag, OwnTagGroup, TagType, Paginated } from '@/types/api';

export interface AdminOwnTagPayload {
    name: string;
    category: TagType;
    group_slug?: string | null;
    is_active?: boolean;
    sort_order?: number;
}

export interface AdminOwnTagBulkResult {
    upserted: number;
    skipped: number;
}

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

export const adminOwnTagsApi = {
    list: (params?: {
        page?: number;
        category?: string;
        search?: string;
        is_active?: boolean;
    }) => api.get<Paginated<OwnTag>>('/admin/own-tags', params),

    groups: async (params?: { category?: string }) => {
        const response = await api.get<OwnTagGroup[] | { data: OwnTagGroup[] }>(
            '/admin/own-tags/groups',
            params,
        );
        if (Array.isArray(response)) {
            return response;
        }
        return response?.data ?? [];
    },

    export: async (params?: { category?: string }) => {
        const response = await api.get<OwnTag[] | { data: OwnTag[] }>('/admin/own-tags/export', params);
        if (Array.isArray(response)) {
            return response;
        }
        return response?.data ?? [];
    },

    create: async (body: AdminOwnTagPayload) =>
        unwrapData(await api.post<OwnTag | { data: OwnTag }>('/admin/own-tags', body)),

    bulk: async (rows: AdminOwnTagPayload[]) =>
        unwrapData(
            await api.post<AdminOwnTagBulkResult | { data: AdminOwnTagBulkResult }>(
                '/admin/own-tags/bulk',
                { rows },
            ),
        ),

    update: async (id: number, body: Partial<AdminOwnTagPayload>) =>
        unwrapData(await api.put<OwnTag | { data: OwnTag }>(`/admin/own-tags/${id}`, body)),

    destroy: (id: number) =>
        api.delete<{ data: { deleted: boolean; deactivated: boolean } }>(`/admin/own-tags/${id}`),
};
