import { ApiError } from '@/platform/api/client';
import type { PlanGateCode, PlanGateInfo } from '@/platform/api/types';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

const PLAN_GATE_CODES = new Set<string>(['plan.access_denied', 'plan.quota_exceeded']);

export function isPlanGateError(err: unknown): err is ApiError {
    if (!(err instanceof ApiError)) {
        return false;
    }
    if (!PLAN_GATE_CODES.has(err.code ?? '')) {
        return false;
    }
    return err.status === 403 || err.status === 429;
}

function toFiniteNumber(value: unknown): number | null {
    const n = typeof value === 'string' ? Number(value) : value;
    return typeof n === 'number' && Number.isFinite(n) ? n : null;
}

function extractPlanGateInfo(err: ApiError): PlanGateInfo {
    const body = (err.data ?? {}) as Record<string, unknown>;
    const nested = (body.data ?? {}) as Record<string, unknown>;
    const params = (
        (body.params && typeof body.params === 'object' ? body.params : null)
        ?? (nested.params && typeof nested.params === 'object' ? nested.params : null)
        ?? {}
    ) as Record<string, unknown>;

    const code = (err.code === 'plan.quota_exceeded'
        ? 'plan.quota_exceeded'
        : 'plan.access_denied') as PlanGateCode;

    return {
        code,
        feature: typeof params.feature === 'string'
            ? params.feature
            : (typeof body.feature === 'string' ? body.feature : null),
        limit: toFiniteNumber(params.limit ?? body.limit),
        used: toFiniteNumber(params.used ?? body.used),
        remaining: toFiniteNumber(params.remaining ?? body.remaining),
    };
}

/**
 * Open the plan-upgrade gate for `plan.access_denied` / `plan.quota_exceeded`.
 * Wired globally into the API client so gated actions are covered without
 * each controller special-casing it.
 */
export function handlePlanGate(err: unknown): void {
    if (!isPlanGateError(err)) {
        return;
    }

    useStrangerStore.getState().openPlanGateModal(extractPlanGateInfo(err));
}
