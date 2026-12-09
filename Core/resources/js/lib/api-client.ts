import { getToken, clearAuth } from '@/lib/auth';
import { isMemberRpcReady } from '@/lib/member-rpc-ready';
import { RealtimeNotConnectedError } from '@/lib/realtime-commands';
import { memberRpcRequest, RealtimeFetchError } from '@/lib/realtime-fetch';
import type {
    PlanAccessDeniedError,
    PlanQuotaExceededError,
    ValidationError,
} from '@/types/api';

const LOCALE_STORAGE_KEY = 'nahsenas_locale';
const WS_READY_WAIT_MS = 20_000;

/** Paths that remain on HTTP (contract 5.0.0 allowlist). Mirror of MemberRpcPathPolicy. */
const HTTP_ONLY_PREFIXES = [
    'auth/phone',
    'account/login',
    'account/logout',
    'account/me',
    'account/active-platform',
    'account/link-platform',
    'account/platform-sync',
    'account/member-token',
    'integration/',
    'realtime/token',
    'realtime/config',
    'broadcasting/auth',
    'location/',
    'chat/media',
    'payments/',
    'plans/purchase/initiate',
    'push-subscriptions',
    'anonymous-link/resolve',
    'anonymous-link/send',
    'profile/avatar',
    'dev/',
    'admin/',
    'miniapp/bootstrap',
] as const;

/** POST-only exact paths (multipart uploads + contract 5.16.0 chat send). */
const HTTP_ONLY_EXACT = ['profile/photos', 'profile/photos/primary', 'ai-onboarding/photos', 'chat/messages'] as const;

/** Authenticated GET catalogs that stay on HTTP (SPA must not wait for WS). */
const HTTP_ALLOWLIST_GET = ['profile/more-info/options'] as const;

function getStoredLocale(): string {
    try {
        return localStorage.getItem(LOCALE_STORAGE_KEY) ?? 'fa';
    } catch {
        return 'fa';
    }
}

export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
        public data?: unknown,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

export class PlanQuotaExceededApiError extends ApiError {
    constructor(public details: PlanQuotaExceededError) {
        super(details.message, 429, details);
        this.name = 'PlanQuotaExceededApiError';
    }
}

export class PlanAccessDeniedApiError extends ApiError {
    constructor(public details: PlanAccessDeniedError) {
        super(details.message, 403, details);
        this.name = 'PlanAccessDeniedApiError';
    }
}

export function isPlanGateError(
    err: unknown,
): err is PlanQuotaExceededApiError | PlanAccessDeniedApiError {
    return err instanceof PlanQuotaExceededApiError || err instanceof PlanAccessDeniedApiError;
}

function errorCodeFromData(data: unknown): string | undefined {
    if (data && typeof data === 'object' && 'code' in data && typeof (data as { code: unknown }).code === 'string') {
        return (data as { code: string }).code;
    }
    return undefined;
}

export class ValidationApiError extends ApiError {
    constructor(public details: ValidationError) {
        super(details.message, 422, details);
        this.name = 'ValidationApiError';
    }
}

type RequestOptions = Omit<RequestInit, 'body'> & {
    body?: unknown;
    params?: Record<string, string | number | boolean | undefined | null | Array<string | number>>;
};

let onUnauthorized: (() => void) | null = null;

export function setUnauthorizedHandler(handler: () => void): void {
    onUnauthorized = handler;
}

function normalizeApiPath(path: string): string {
    return path.replace(/^\//, '');
}

function isHttpOnlyPath(path: string, method?: string): boolean {
    const normalized = normalizeApiPath(path);
    const httpMethod = method?.toUpperCase();

    for (const exact of HTTP_ALLOWLIST_GET) {
        if (normalized === exact) {
            return !httpMethod || httpMethod === 'GET';
        }
    }

    for (const exact of HTTP_ONLY_EXACT) {
        // POST-only exact paths — gallery list/delete/reorder/primary and GET chat/messages stay on WS RPC.
        // Mini App thread send must use client-send-message whisper, not this HTTP path.
        if (normalized === exact) {
            return !httpMethod || httpMethod === 'POST';
        }
    }

    for (const prefix of HTTP_ONLY_PREFIXES) {
        if (prefix.endsWith('/')) {
            if (normalized === prefix.slice(0, -1) || normalized.startsWith(prefix)) {
                return true;
            }
            continue;
        }
        if (normalized === prefix || normalized.startsWith(`${prefix}/`)) {
            return true;
        }
    }

    return false;
}

function buildUrl(path: string, params?: RequestOptions['params']): string {
    const url = new URL(`/api${path.startsWith('/') ? path : `/${path}`}`, window.location.origin);
    if (params) {
        for (const [key, value] of Object.entries(params)) {
            if (value === undefined || value === null || value === '') {
                continue;
            }
            if (Array.isArray(value)) {
                for (const item of value) {
                    url.searchParams.append(`${key}[]`, String(item));
                }
                continue;
            }
            url.searchParams.set(key, String(value));
        }
    }
    return url.toString();
}

function throwFromHttpData(status: number, data: unknown): never {
    if (status === 401) {
        clearAuth();
        onUnauthorized?.();
    }

    const code = errorCodeFromData(data);
    if (status === 429 && code === 'plan.quota_exceeded') {
        throw new PlanQuotaExceededApiError(data as PlanQuotaExceededError);
    }
    if (status === 403 && code === 'plan.access_denied') {
        throw new PlanAccessDeniedApiError(data as PlanAccessDeniedError);
    }

    if (status === 422) {
        throw new ValidationApiError(data as ValidationError);
    }

    throw new ApiError(
        (data as { message?: string })?.message ?? 'Request failed',
        status,
        data,
    );
}

function mapRpcError(error: unknown): never {
    if (error instanceof RealtimeNotConnectedError) {
        throw new ApiError(error.message, 503, { code: 'realtime.not_connected' });
    }

    if (error instanceof RealtimeFetchError) {
        const status = 'status' in error && typeof (error as { status?: number }).status === 'number'
            ? (error as { status: number }).status
            : 422;
        const data = 'data' in error ? (error as { data: unknown }).data : undefined;

        if (status === 401) {
            clearAuth();
            onUnauthorized?.();
        }
        const code = errorCodeFromData(data);
        if (status === 429 && code === 'plan.quota_exceeded') {
            throw new PlanQuotaExceededApiError((data ?? { message: error.message }) as PlanQuotaExceededError);
        }
        if (status === 403 && code === 'plan.access_denied') {
            throw new PlanAccessDeniedApiError((data ?? { message: error.message }) as PlanAccessDeniedError);
        }
        if (status === 422) {
            throw new ValidationApiError((data ?? { message: error.message }) as ValidationError);
        }

        throw new ApiError(error.message, status, data);
    }

    throw error;
}

async function waitForMemberRpcReady(timeoutMs = WS_READY_WAIT_MS): Promise<void> {
    if (isMemberRpcReady()) {
        return;
    }

    // Without a Sanctum token Echo never connects — fail immediately (avoid 20s skeleton).
    if (!getToken()) {
        throw new ApiError('WebSocket is not connected', 503, { code: 'realtime.not_connected' });
    }

    const started = Date.now();
    while (Date.now() - started < timeoutMs) {
        await new Promise((resolve) => setTimeout(resolve, 50));
        if (isMemberRpcReady()) {
            return;
        }
    }

    throw new ApiError('WebSocket is not connected', 503, { code: 'realtime.not_connected' });
}

function paramsToRecord(
    params?: RequestOptions['params'],
    body?: unknown,
): Record<string, unknown> {
    const fromParams: Record<string, unknown> = {};
    if (params) {
        for (const [key, value] of Object.entries(params)) {
            if (value === undefined || value === null || value === '') {
                continue;
            }
            fromParams[key] = value;
        }
    }

    if (body !== undefined && body !== null && typeof body === 'object' && !Array.isArray(body) && !(body instanceof FormData)) {
        return { ...(body as Record<string, unknown>), ...fromParams };
    }

    return fromParams;
}

async function httpFetch<T>(path: string, options: RequestOptions = {}): Promise<{ status: number; data: T }> {
    const { body, params, headers, ...rest } = options;
    const token = getToken();
    const isFormData = body instanceof FormData;

    const response = await fetch(buildUrl(path, params), {
        ...rest,
        headers: {
            Accept: 'application/json',
            'Accept-Language': getStoredLocale(),
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
            ...headers,
        },
        body: body !== undefined ? (isFormData ? body : JSON.stringify(body)) : undefined,
    });

    if (response.status === 204) {
        return { status: response.status, data: undefined as T };
    }

    const data = await response.json().catch(() => ({}));

    if (response.ok) {
        return { status: response.status, data: data as T };
    }

    throwFromHttpData(response.status, data);
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
    const { status, data } = await apiRequestWithStatus<T>(path, options);
    if (status === 204) {
        return undefined as T;
    }

    return data;
}

export type ApiResponseWithStatus<T> = {
    status: number;
    data: T;
};

export async function apiRequestWithStatus<T>(
    path: string,
    options: RequestOptions = {},
): Promise<ApiResponseWithStatus<T>> {
    const method = (options.method ?? 'GET').toUpperCase();
    const isFormData = options.body instanceof FormData;
    const normalized = normalizeApiPath(path);

    if (isFormData || isHttpOnlyPath(normalized, method)) {
        return httpFetch<T>(path, options);
    }

    try {
        await waitForMemberRpcReady();
        const rpcParams =
            method === 'GET' || method === 'HEAD' || method === 'DELETE'
                ? paramsToRecord(options.params)
                : paramsToRecord(options.params, options.body);

        return await memberRpcRequest<T>(method, normalized, rpcParams);
    } catch (error) {
        mapRpcError(error);
    }
}

export const api = {
    get: <T>(path: string, params?: RequestOptions['params']) =>
        apiRequest<T>(path, { method: 'GET', params }),

    post: <T>(path: string, body?: unknown) =>
        apiRequest<T>(path, { method: 'POST', body }),

    put: <T>(path: string, body?: unknown) =>
        apiRequest<T>(path, { method: 'PUT', body }),

    patch: <T>(path: string, body?: unknown) =>
        apiRequest<T>(path, { method: 'PATCH', body }),

    delete: <T>(path: string) => apiRequest<T>(path, { method: 'DELETE' }),

    postForm: <T>(path: string, formData: FormData) =>
        apiRequest<T>(path, { method: 'POST', body: formData }),
};
