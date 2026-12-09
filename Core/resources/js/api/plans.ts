import { api } from '@/lib/api-client';
import type { Payment } from '@/types/api';

export type PlanDuration = '1_month' | '6_months' | '1_year';
export type PlanAccess = 'denied' | 'binary' | 'quota' | 'unlimited';
export type PlanQuotaPeriod = 'discovery_period' | 'subscription' | 'none';

export interface PlanPrice {
    id: number;
    duration: PlanDuration;
    discount_type: 'none' | 'percentage' | 'fixed';
    discount_value: number;
    discount_percent: number;
    base_price_irr: number;
    discount_amount_irr: number;
    price_irr: number;
    is_purchasable: boolean;
    is_active: boolean;
    sort_order: number;
}

export interface PlanEntitlement {
    feature_key: string;
    access: PlanAccess;
    quota_limit: number | null;
    quota_period: PlanQuotaPeriod;
    limits_by_gender?: Record<string, number> | null;
}

export interface PlanCatalogItem {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_free_tier: boolean;
    is_active: boolean;
    sort_order: number;
    prices: PlanPrice[];
    entitlements: Record<string, PlanEntitlement>;
}

export interface CurrentPlanSnapshot {
    subscription: {
        plan: {
            id: number;
            code: string;
            name: string;
            is_free_tier: boolean;
            sort_order: number;
        };
        starts_at: string | null;
        ends_at: string | null;
        source: string | null;
        status: string | null;
        duration: string | null;
    };
    scheduled: {
        plan: { id: number; code: string; name: string };
        starts_at: string | null;
        ends_at: string | null;
        source: string;
    } | null;
    entitlements: Record<string, PlanEntitlement>;
    remaining_quotas: Record<string, number | null>;
}

export interface PurchaseInitiateResponse {
    payment_id: number;
    redirect_url: string | null;
    status: string;
}

export const plansApi = {
    catalog: () => api.get<PlanCatalogItem[]>('/plans'),
    me: () => api.get<CurrentPlanSnapshot>('/plans/me'),
    initiatePurchase: (planPriceId: number, returnUrl?: string) =>
        api.post<PurchaseInitiateResponse>('/plans/purchase/initiate', {
            plan_price_id: planPriceId,
            ...(returnUrl ? { return_url: returnUrl } : {}),
        }),
    paymentStatus: (paymentId: number) => api.get<Payment>(`/plans/purchase/${paymentId}`),
    cancelPurchase: (paymentId: number) =>
        api.post<Payment>(`/plans/purchase/${paymentId}/cancel`),
};
