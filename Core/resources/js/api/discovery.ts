import { api } from '@/lib/api-client';
import type {
    DiscoveryFilters,
    DiscoveryListMeta,
    DiscoveryListPage,
    DiscoveryExhaustedResult,
} from '@/types/api';

export type DiscoveryListParams = {
    page: number;
    age_min?: number | null;
    age_max?: number | null;
    province_id?: number | null;
};

export const discoveryApi = {
    meta: () => api.get<DiscoveryListMeta>('/discovery/meta'),

    list: (params: DiscoveryListParams | number) => {
        const query =
            typeof params === 'number'
                ? { page: params }
                : {
                      page: params.page,
                      ...(params.age_min != null ? { age_min: params.age_min } : {}),
                      ...(params.age_max != null ? { age_max: params.age_max } : {}),
                      ...(params.province_id != null ? { province_id: params.province_id } : {}),
                  };

        return api.get<DiscoveryListPage>('/discovery/list', query);
    },

    updateFilters: (filters: DiscoveryFilters | null) =>
        api.put<{ filters: DiscoveryFilters | null }>('/discovery/filters', {
            age_min: filters?.age_min ?? null,
            age_max: filters?.age_max ?? null,
            province_id: filters?.province_id ?? null,
        }),

    markExhausted: () => api.post<DiscoveryExhaustedResult>('/discovery/exhausted'),

    markSeen: (userId: number) =>
        api.post<{ seen: boolean; user_id: number }>('/discovery/seen', { user_id: userId }),

    report: (reportedUserId: number, reason?: string | null) =>
        api.post<{ message: string }>('/discovery/report', {
            reported_user_id: reportedUserId,
            reason: reason ?? null,
        }),
};
