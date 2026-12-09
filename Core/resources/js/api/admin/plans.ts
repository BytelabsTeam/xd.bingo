import { api } from '@/lib/api-client';
import type { PlanCatalogItem, CurrentPlanSnapshot } from '@/api/plans';

export const adminPlansApi = {
    list: () => api.get<PlanCatalogItem[]>('/admin/plans'),
    show: (id: number) => api.get<PlanCatalogItem>(`/admin/plans/${id}`),
    update: (id: number, body: { name?: string; description?: string | null; is_active?: boolean; sort_order?: number }) =>
        api.put<PlanCatalogItem>(`/admin/plans/${id}`, body),
    upsertPrice: (
        id: number,
        body: {
            duration: string;
            price_irr: number;
            discount_type?: string;
            discount_value?: number;
            is_active?: boolean;
            sort_order?: number;
        },
    ) => api.put<PlanCatalogItem>(`/admin/plans/${id}/prices`, body),
    upsertEntitlement: (
        id: number,
        body: {
            feature_key: string;
            access: string;
            quota_limit?: number | null;
            quota_period?: string;
            limits_by_gender?: Record<string, number> | null;
        },
    ) => api.put<PlanCatalogItem>(`/admin/plans/${id}/entitlements`, body),
    member: (userId: number) => api.get<CurrentPlanSnapshot>(`/admin/plans/members/${userId}`),
    grant: (userId: number, body: { plan_id: number; ends_at: string; note?: string }) =>
        api.post(`/admin/plans/members/${userId}/grant`, body),
    revoke: (userId: number, reason?: string) =>
        api.post(`/admin/plans/members/${userId}/revoke`, { reason }),
};
