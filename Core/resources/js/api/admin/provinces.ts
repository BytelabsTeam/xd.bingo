import { api } from '@/lib/api-client';
import type { Paginated } from '@/types/api';
import type { AdminLocationRef } from '@/api/admin/cities';

export interface AdminProvince {
    id: number;
    country_id: number | null;
    country: AdminLocationRef | null;
    name: string;
    slug: string;
    sort_order: number;
    city_count: number;
    user_count: number;
    is_ai_created: boolean;
    created_at: string | null;
}

export interface AdminProvincePayload {
    country_id: number;
    name: string;
    sort_order?: number;
}

export interface AdminProvinceUpdatePayload {
    name: string;
    sort_order?: number;
}

export interface AdminCountryOption {
    id: number;
    name: string;
    slug: string;
}

export interface AdminProvinceOption {
    id: number;
    name: string;
    slug: string;
    country_id: number | null;
}

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

function unwrapList<T>(response: T[] | { data: T[] }): T[] {
    if (Array.isArray(response)) {
        return response;
    }
    return response?.data ?? [];
}

export const adminProvincesApi = {
    list: (params?: {
        page?: number;
        country_id?: number;
        search?: string;
        ai_created?: boolean;
    }) => api.get<Paginated<AdminProvince>>('/admin/provinces', params),

    create: async (body: AdminProvincePayload) =>
        unwrapData(
            await api.post<AdminProvince | { data: AdminProvince }>('/admin/provinces', body),
        ),

    update: async (id: number, body: AdminProvinceUpdatePayload) =>
        unwrapData(
            await api.put<AdminProvince | { data: AdminProvince }>(`/admin/provinces/${id}`, body),
        ),

    destroy: (id: number) => api.delete<{ ok: boolean }>(`/admin/provinces/${id}`),

    countryOptions: async () =>
        unwrapList(
            await api.get<AdminCountryOption[] | { data: AdminCountryOption[] }>(
                '/admin/location-options/countries',
            ),
        ),

    provinceOptions: async (params?: { country_id?: number }) =>
        unwrapList(
            await api.get<AdminProvinceOption[] | { data: AdminProvinceOption[] }>(
                '/admin/location-options/provinces',
                params,
            ),
        ),
};
