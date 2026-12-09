import { api } from '@/lib/api-client';
import type { Paginated, TagType } from '@/types/api';

export interface AdminTag {
    id: number;
    name: string;
    name_normalized: string;
    type: TagType;
    is_active: boolean;
    self_count: number;
    desired_count: number;
    own_tag: { id: number; name: string } | null;
    created_at: string | null;
}

export interface AdminTagPayload {
    name: string;
    type: TagType;
}

export interface AdminTagUpdatePayload {
    name: string;
    is_active?: boolean;
}

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

export const adminTagsApi = {
    list: (params?: {
        page?: number;
        type?: string;
        search?: string;
        is_active?: boolean;
    }) => api.get<Paginated<AdminTag>>('/admin/tags', params),

    create: async (body: AdminTagPayload) =>
        unwrapData(await api.post<AdminTag | { data: AdminTag }>('/admin/tags', body)),

    update: async (id: number, body: AdminTagUpdatePayload) =>
        unwrapData(await api.put<AdminTag | { data: AdminTag }>(`/admin/tags/${id}`, body)),

    destroy: (id: number) => api.delete<{ ok: boolean }>(`/admin/tags/${id}`),

    merge: async (id: number, body: { target_tag_id: number }) =>
        unwrapData(
            await api.post<AdminTag | { data: AdminTag }>(`/admin/tags/${id}/merge`, body),
        ),
};
