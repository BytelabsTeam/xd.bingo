import { api } from '@/lib/api-client';
import type { Paginated } from '@/types/api';

export interface AdminLocationRef {
    id: number;
    name: string;
}

export interface AdminCity {
    id: number;
    province_id: number;
    province: AdminLocationRef | null;
    country: AdminLocationRef | null;
    name: string;
    slug: string;
    latitude: number | null;
    longitude: number | null;
    sort_order: number;
    user_count: number;
    is_ai_created: boolean;
    created_at: string | null;
}

export interface AdminCityPayload {
    province_id: number;
    name: string;
    latitude?: number | null;
    longitude?: number | null;
    sort_order?: number;
}

export interface AdminCityUpdatePayload {
    name: string;
    latitude?: number | null;
    longitude?: number | null;
    sort_order?: number;
}

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

export const adminCitiesApi = {
    list: (params?: {
        page?: number;
        province_id?: number;
        country_id?: number;
        search?: string;
        ai_created?: boolean;
    }) => api.get<Paginated<AdminCity>>('/admin/cities', params),

    create: async (body: AdminCityPayload) =>
        unwrapData(await api.post<AdminCity | { data: AdminCity }>('/admin/cities', body)),

    update: async (id: number, body: AdminCityUpdatePayload) =>
        unwrapData(await api.put<AdminCity | { data: AdminCity }>(`/admin/cities/${id}`, body)),

    destroy: (id: number) => api.delete<{ ok: boolean }>(`/admin/cities/${id}`),
};
