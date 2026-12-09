import { CORE_API, CORE_BASE_URL } from '@/platform/api/endpoints';
import { useDebugStore, type DebugRequestEntry } from './debugStore';

export const MAX_BODY_LENGTH = 4096;

export type DebugRequestTarget = 'core' | 'platform' | 'chat' | 'ai' | 'auth' | 'realtime' | 'other';

const SENSITIVE_KEYS = new Set([
    'token',
    'authorization',
    'password',
    'secret',
    'access_token',
    'refresh_token',
]);

export function redactSensitive(value: unknown, depth = 0): unknown {
    if (depth > 8 || value == null) {
        return value;
    }

    if (Array.isArray(value)) {
        return value.map((item) => redactSensitive(item, depth + 1));
    }

    if (typeof value === 'object') {
        const out: Record<string, unknown> = {};
        for (const [key, val] of Object.entries(value as Record<string, unknown>)) {
            if (SENSITIVE_KEYS.has(key.toLowerCase())) {
                out[key] = '[REDACTED]';
            } else {
                out[key] = redactSensitive(val, depth + 1);
            }
        }
        return out;
    }

    return value;
}

export function serializeDebugBody(body: BodyInit | null | undefined): string | undefined {
    if (body == null) {
        return undefined;
    }
    if (body instanceof FormData) {
        const fields: string[] = [];
        body.forEach((value, key) => {
            if (typeof value === 'string') {
                fields.push(`${key}=${value}`);
            } else {
                fields.push(`${key}=[Blob ${value.size}b]`);
            }
        });
        return fields.length > 0 ? fields.join(', ') : '[FormData]';
    }
    if (typeof body === 'string') {
        return truncateDebugBody(body);
    }
    return truncateDebugBody(body);
}

export function truncateDebugBody(value: unknown): string | undefined {
    if (value === undefined || value === null) {
        return undefined;
    }

    let text: string;
    if (typeof value === 'string') {
        text = value;
    } else {
        try {
            text = JSON.stringify(redactSensitive(value), null, 2);
        } catch {
            text = String(value);
        }
    }

    if (text.length > MAX_BODY_LENGTH) {
        return `${text.slice(0, MAX_BODY_LENGTH)}\n…[truncated]`;
    }
    return text;
}

export function resolveRequestTarget(url: string): DebugRequestTarget {
    const normalized = url.toLowerCase();

    if (normalized.includes('/api/auth/')) {
        return 'auth';
    }
    if (normalized.includes('/broadcasting/') || normalized.includes('reverb') || normalized.includes('pusher')) {
        return 'realtime';
    }
    if (normalized.includes('/ai-match') || normalized.includes('/ai-onboarding')) {
        return 'ai';
    }
    if (
        normalized.includes('/api/chat')
        || normalized.includes(`${CORE_BASE_URL.toLowerCase()}/api/chat`)
    ) {
        return 'chat';
    }
    if (
        normalized.startsWith(CORE_API.toLowerCase())
        || normalized.includes(`${CORE_BASE_URL.toLowerCase()}/api`)
    ) {
        return 'core';
    }
    if (normalized.includes('/api/miniapp') || normalized.includes('/api/dev')) {
        return 'platform';
    }
    if (normalized.startsWith('/api/')) {
        return 'platform';
    }

    return 'other';
}

export function isRequestFailed(entry: DebugRequestEntry): boolean {
    if (entry.error) {
        return true;
    }
    if (entry.status == null) {
        return true;
    }
    if (entry.status >= 400) {
        return true;
    }
    if (entry.ok === false) {
        return true;
    }
    return false;
}

export interface ApiTraceInput {
    method: string;
    url: string;
    status: number | null;
    durationMs: number;
    requestBody?: string;
    responseBody?: string;
    error?: string;
    ok?: boolean;
    target?: DebugRequestTarget;
}

export function recordApiCall(input: ApiTraceInput): void {
    const target = input.target ?? resolveRequestTarget(input.url);
    const ok = input.ok ?? (
        !input.error
        && input.status != null
        && input.status >= 200
        && input.status < 400
    );

    useDebugStore.getState().addRequest({
        ...input,
        target,
        ok,
    });
}

function inferOkFromJson(json: unknown, httpOk: boolean): boolean {
    if (!httpOk) {
        return false;
    }
    if (json && typeof json === 'object' && 'success' in (json as Record<string, unknown>)) {
        return (json as Record<string, unknown>).success !== false;
    }
    return true;
}

/** Central fetch wrapper — records every Core / platform / auth request. */
export async function traceFetch(
    url: string,
    options: RequestInit = {},
    trace: { requestBody?: string } = {},
): Promise<Response> {
    const method = (options.method ?? 'GET').toUpperCase();
    const started = performance.now();
    let status: number | null = null;
    let responseBody: string | undefined;
    let errorMsg: string | undefined;
    let ok = false;

    try {
        const res = await fetch(url, options);
        status = res.status;

        const contentType = res.headers.get('Content-Type') ?? '';
        if (contentType.includes('json') || contentType.includes('text')) {
            try {
                const cloned = res.clone();
                if (contentType.includes('json')) {
                    const json = await cloned.json();
                    responseBody = truncateDebugBody(json);
                    ok = inferOkFromJson(json, res.ok);
                } else {
                    const text = await cloned.text();
                    responseBody = truncateDebugBody(text);
                    ok = res.ok;
                }
            } catch {
                ok = res.ok;
            }
        } else {
            ok = res.ok;
            if (res.ok) {
                responseBody = `[${contentType || 'binary'} ${res.headers.get('Content-Length') ?? '?'} bytes]`;
            }
        }

        return res;
    } catch (err) {
        errorMsg = err instanceof Error ? err.message : String(err);
        ok = false;
        throw err;
    } finally {
        recordApiCall({
            method,
            url,
            status,
            durationMs: Math.round(performance.now() - started),
            requestBody: trace.requestBody,
            responseBody,
            error: errorMsg,
            ok,
        });
    }
}
