import { api } from '@/lib/api-client';
import type { AdminRevenueGranularity, AdminRevenueReport } from '@/types/admin';

export type AdminRevenueReportParams = {
    from?: string;
    to?: string;
    granularity?: AdminRevenueGranularity;
    plan_code?: string;
    duration?: string;
};

export const adminEconomyApi = {
    revenueReport: (params: AdminRevenueReportParams = {}) =>
        api.get<AdminRevenueReport>('/admin/economy/revenue-report', {
            from: params.from,
            to: params.to,
            granularity: params.granularity,
            plan_code: params.plan_code,
            duration: params.duration,
        }),
};
