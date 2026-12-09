import { formatUserError } from '@/platform/errors/userError';
import { isTelegramMockMode } from '@/platform/telegram/mockTelegramWebApp';
import {
    parseTelegramUserIdFromInitData,
    waitForTelegramInitData,
} from '@/platform/telegram/initData';
import { VITE } from '@/platform/viteEnv';
import {
    serializeDebugBody,
    traceFetch,
} from '@/platform/debug/debugApiTrace';
import { setAdminUser, setBetaUser } from '@/platform/debug/debugFlags';
import { logDebug } from '@/platform/debug/debugLog';
import {
    AUTH_URL,
    CORE_API,
    NAHSENAS_CONTRACT_VERSION,
    TOKEN_KEY,
    TOKEN_USER_KEY,
} from './endpoints';
import type { ApiEnvelope, DebugPayload } from './types';

function resetSessionAfterIdentityChange(): void {
    void import('@/platform/lib/sessionReset').then((m) => m.resetClientSessionState());
}

type RequestOptions = RequestInit & {
    skipAuth?: boolean;
    includeJsonContentType?: boolean;
    /** When true, send X-Platform (Core member REST). Platform-only routes omit it. */
    core?: boolean;
    /** @internal prevents infinite 401 → re-auth → 401 loops */
    _authRetried?: boolean;
};

/**
 * Same as `Error`, but carries the HTTP status and the envelope's `data` payload
 * so callers can react to specific server-driven states (e.g. the AI onboarding
 * gate's `{ onboarding_completed: false }`) without parsing message strings.
 */
export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly data?: unknown,
        /** Core `ApiErrorCode` from the envelope — `data` only keeps it for the special-cased statuses. */
        public readonly code?: string,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

let initDataProvider: (() => string) | null = null;
let devUserIdProvider: (() => string) | null = null;
let debugHandler: ((debug: DebugPayload, message: string) => void) | null = null;
let planGateHandler: ((err: ApiError) => void) | null = null;
let primaryFaceRequiredHandler: ((err: ApiError) => void) | null = null;
let featureDisabledHandler: ((err: ApiError) => void) | null = null;
let accountDeletedHandler: ((err: ApiError) => void) | null = null;
let partnerDeletedHandler: ((err: ApiError) => void) | null = null;

export function configureApiClient(options: {
    getInitData: () => string;
    getDevUserId: () => string;
    onDebug?: (debug: DebugPayload, message: string) => void;
    onPlanGate?: (err: ApiError) => void;
    onPrimaryFaceRequired?: (err: ApiError) => void;
    onFeatureDisabled?: (err: ApiError) => void;
    onAccountDeleted?: (err: ApiError) => void;
    onPartnerDeleted?: (err: ApiError) => void;
}): void {
    initDataProvider = options.getInitData;
    devUserIdProvider = options.getDevUserId;
    debugHandler = options.onDebug ?? null;
    planGateHandler = options.onPlanGate ?? null;
    primaryFaceRequiredHandler = options.onPrimaryFaceRequired ?? null;
    featureDisabledHandler = options.onFeatureDisabled ?? null;
    accountDeletedHandler = options.onAccountDeleted ?? null;
    partnerDeletedHandler = options.onPartnerDeleted ?? null;
}

function buildApiError(json: ApiEnvelope<unknown>, status: number, message: string): ApiError {
    const isFeatureDisabled = status === 503 && json.code === 'feature.disabled';
    const isAccountDeleted = status === 403 && json.code === 'account.deleted';
    const isPartnerDeleted = status === 422 && json.code === 'chat.partner_deleted';
    const isPlanGate = (status === 403 || status === 429)
        && (json.code === 'plan.access_denied' || json.code === 'plan.quota_exceeded');
    const isPrimaryFaceRequired = status === 422
        && (json.code === 'profile.primary_face_required' || json.code === 'matching.photo_face_required');
    const data = isFeatureDisabled || isAccountDeleted || isPartnerDeleted || isPlanGate || isPrimaryFaceRequired
        ? json
        : json.data;
    const err = new ApiError(message, status, data, typeof json.code === 'string' ? json.code : undefined);
    if (isPlanGate) {
        planGateHandler?.(err);
    }
    if (isPrimaryFaceRequired) {
        primaryFaceRequiredHandler?.(err);
    }
    if (isFeatureDisabled) {
        featureDisabledHandler?.(err);
    }
    if (isAccountDeleted) {
        accountDeletedHandler?.(err);
    }
    if (isPartnerDeleted) {
        partnerDeletedHandler?.(err);
    }
    return err;
}

function isDevMockMode(): boolean {
    return isTelegramMockMode();
}

/** Shared mint so parallel apiRequest callers coalesce into one POST /api/auth/bale. */
let authInFlight: Promise<void> | null = null;
/** Bumped on token clear so a stale in-flight mint cannot overwrite a newer identity. */
let authGeneration = 0;

/**
 * Durable primary store (survives Telegram WebView close) with sessionStorage mirror
 * for same-tab readers. Migrates session-only values into localStorage on read.
 */
function readAuthStorage(key: string): string {
    try {
        const fromLocal = localStorage.getItem(key) || '';
        if (fromLocal) {
            try {
                if (sessionStorage.getItem(key) !== fromLocal) {
                    sessionStorage.setItem(key, fromLocal);
                }
            } catch {
                // sessionStorage may be unavailable in some WebView modes
            }
            return fromLocal;
        }

        const fromSession = sessionStorage.getItem(key) || '';
        if (fromSession) {
            try {
                localStorage.setItem(key, fromSession);
            } catch {
                // localStorage may be unavailable / quota exceeded
            }
        }
        return fromSession;
    } catch {
        try {
            return sessionStorage.getItem(key) || '';
        } catch {
            return '';
        }
    }
}

function writeAuthStorage(key: string, value: string): void {
    try {
        localStorage.setItem(key, value);
    } catch {
        // ignore quota / private mode
    }
    try {
        sessionStorage.setItem(key, value);
    } catch {
        // ignore
    }
}

function clearAuthStorage(key: string): void {
    try {
        localStorage.removeItem(key);
    } catch {
        // ignore
    }
    try {
        sessionStorage.removeItem(key);
    } catch {
        // ignore
    }
}

function getToken(): string {
    return readAuthStorage(TOKEN_KEY);
}

function getTokenUserId(): string {
    return readAuthStorage(TOKEN_USER_KEY);
}

export function setToken(token: string, externalUserId?: string): void {
    if (token) {
        writeAuthStorage(TOKEN_KEY, token);
        if (externalUserId) {
            writeAuthStorage(TOKEN_USER_KEY, externalUserId);
        }
    } else {
        authGeneration += 1;
        authInFlight = null;
        clearAuthStorage(TOKEN_KEY);
        clearAuthStorage(TOKEN_USER_KEY);
    }
}

export function clearAuthToken(): void {
    setToken('');
}

export function getAuthToken(): string {
    return getToken();
}

export function syncDevAuthWithCurrentUser(): void {
    if (!isDevMockMode()) {
        return;
    }

    const currentDevUser = devUserIdProvider?.() ?? '';
    if (!currentDevUser) {
        return;
    }

    const token = getToken();
    const tokenUser = getTokenUserId();

    // Clear when user changed, or when a token exists without a bound user id.
    if (token && (!tokenUser || tokenUser !== currentDevUser)) {
        setToken('');
        resetSessionAfterIdentityChange();
    }
}

/** Clear Bearer when it belongs to a different (or unknown) Telegram user. */
function clearTokenIfIdentityMismatch(telegramUserId: string | null): void {
    const token = getToken();
    if (!token || !telegramUserId) {
        return;
    }

    const tokenUserId = getTokenUserId();
    if (!tokenUserId || tokenUserId !== telegramUserId) {
        setToken('');
        resetSessionAfterIdentityChange();
    }
}

function isCoreUrl(url: string): boolean {
    return url.startsWith(CORE_API) || url.startsWith(VITE.coreBaseUrl);
}

function buildHeaders(options: RequestOptions = {}, absoluteUrl = ''): HeadersInit {
    const includeJson = options.includeJsonContentType !== false;
    const headers: Record<string, string> = { Accept: 'application/json' };

    if (includeJson && !(options.body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
    }

    const devUserId = devUserIdProvider?.() ?? '';
    if (devUserId && isDevMockMode()) {
        headers['X-Dev-Telegram-User-Id'] = devUserId;
        headers['X-Dev-Bale-User-Id'] = devUserId;
    }

    const token = getToken();
    if (token) {
        headers.Authorization = `Bearer ${token}`;
    } else {
        const initData = initDataProvider?.() ?? '';
        if (initData) {
            headers['X-Telegram-Init-Data'] = initData;
            headers['X-Bale-Init-Data'] = initData;
        }
    }

    const startParam = (() => {
        try {
            const params = new URLSearchParams(window.location.search);
            return params.get('tgWebAppStartParam') || params.get('startapp') || '';
        } catch {
            return '';
        }
    })();
    if (startParam) {
        headers['X-Miniapp-Start-Param'] = startParam;
    }

    const useCore = options.core ?? isCoreUrl(absoluteUrl);
    if (useCore && token) {
        headers['X-Platform'] = 'bale';
        headers['X-Contract-Version'] = NAHSENAS_CONTRACT_VERSION;
    }

    return headers;
}

async function parseJson<T>(res: Response): Promise<ApiEnvelope<T> & Record<string, unknown>> {
    return res.json().catch(() => ({} as ApiEnvelope<T>));
}

function extractApiErrorMessage(json: ApiEnvelope<unknown>): string {
    const message = json.message?.trim();
    if (message) {
        return formatUserError(message);
    }

    const errors = json.errors || {};
    for (const values of Object.values(errors)) {
        const items = Array.isArray(values) ? values : [values];
        for (const value of items) {
            if (typeof value === 'string' && value.trim()) {
                return formatUserError(value.trim());
            }
        }
    }

    return 'خطایی رخ داد. لطفاً دوباره تلاش کنید.';
}

/** Unwrap platform `{ success, data }` or return Core JSON as-is. */
function unwrapPayload<T>(json: ApiEnvelope<T> & Record<string, unknown>): T {
    if (typeof json.success === 'boolean') {
        return (json.data ?? json) as T;
    }

    return json as unknown as T;
}

function applyAuthMemberFlags(member: Record<string, unknown> | undefined | null): void {
    if (!member) {
        return;
    }
    if ('is_beta' in member) {
        setBetaUser(Boolean(member.is_beta));
    }
    if ('is_admin' in member) {
        setAdminUser(Boolean(member.is_admin));
    }
}

async function tracedFetch(
    url: string,
    options: RequestInit,
    trace: { requestBody?: string } = {},
): Promise<Response> {
    return traceFetch(url, options, trace);
}

function resolveBoundTelegramUserId(initData: string): string | undefined {
    // Never prefer getDevTelegramUserId() outside mock mode — it defaults to a
    // fake id (e.g. 123456789) which then fails clearTokenIfIdentityMismatch
    // and remints on every ensureAuthenticated call in production.
    if (isDevMockMode()) {
        return (devUserIdProvider?.() ?? '') || undefined;
    }

    return parseTelegramUserIdFromInitData(initData) || undefined;
}

async function mintMemberToken(gen: number, initData: string): Promise<void> {
    logDebug('info', 'auth', 'POST /api/auth/bale');

    const res = await tracedFetch(AUTH_URL, {
        method: 'POST',
        headers: buildHeaders({ includeJsonContentType: true, core: false }, AUTH_URL),
        body: JSON.stringify({ init_data: initData }),
    });

    const json = await parseJson<{ token: string; member?: Record<string, unknown> }>(res);
    if (!res.ok || json.success === false) {
        logDebug('error', 'auth', 'Authentication failed', {
            status: res.status,
            message: json.message,
        });
        if (json.debug) {
            debugHandler?.(json.debug, json.message || 'احراز هویت ناموفق بود.');
        }
        throw new ApiError(json.message || 'احراز هویت ناموفق بود.', res.status, json.data);
    }

    const payload = (json.data ?? json) as { token?: string; member?: Record<string, unknown> };
    const token = payload.token ?? (json as { token?: string }).token;
    if (!token) {
        logDebug('error', 'auth', 'Auth response missing token');
        throw new Error('توکن دریافت نشد.');
    }

    // Token was cleared (identity switch / 401) while this mint was in flight — discard.
    if (gen !== authGeneration) {
        return;
    }

    const member = payload.member ?? (json as { member?: Record<string, unknown> }).member;
    applyAuthMemberFlags(member);
    logDebug('info', 'auth', 'Authentication succeeded', {
        is_beta: member?.is_beta,
        is_admin: member?.is_admin,
    });

    setToken(token, resolveBoundTelegramUserId(initData));
}

export async function ensureAuthenticated(remintAttempt = 0): Promise<void> {
    syncDevAuthWithCurrentUser();

    const initData = isDevMockMode()
        ? (initDataProvider?.() ?? '')
        : await waitForTelegramInitData();

    if (!isDevMockMode()) {
        const telegramUserId = parseTelegramUserIdFromInitData(initData);
        const token = getToken();

        if (!initData) {
            if (token) {
                setToken('');
                resetSessionAfterIdentityChange();
            }

            throw new Error('داده‌های احراز هویت بله در دسترس نیست. مینی‌اپ را از داخل بله باز کنید.');
        }

        clearTokenIfIdentityMismatch(telegramUserId);
    }

    if (getToken()) {
        return;
    }

    if (!authInFlight) {
        const gen = authGeneration;
        const pending = mintMemberToken(gen, initData);
        authInFlight = pending;
        void pending.finally(() => {
            if (authInFlight === pending) {
                authInFlight = null;
            }
        });
    }

    await authInFlight;

    if (!getToken()) {
        if (remintAttempt >= 1) {
            throw new Error('توکن دریافت نشد.');
        }
        return ensureAuthenticated(1);
    }
}

function resolveUrl(path: string, base: string): string {
    if (path.startsWith('http://') || path.startsWith('https://')) {
        return path;
    }

    // Same-origin Telegram platform routes (e.g. /api/auth/bale, /api/miniapp/…).
    if (path.startsWith('/api/')) {
        return path;
    }

    const normalizedBase = base.replace(/\/$/, '');
    const normalizedPath = path.startsWith('/') ? path : `/${path}`;

    return `${normalizedBase}${normalizedPath}`;
}

/** Paths that remain on HTTP (contract 5.0.0 allowlist). Mirror Core MemberRpcPathPolicy. */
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

const HTTP_ONLY_EXACT = ['profile/photos', 'profile/photos/primary', 'ai-onboarding/photos'] as const;

function normalizeApiPath(path: string): string {
    return path.replace(/^\//, '');
}

/**
 * Contract 5.0.0 allowlist — multipart upload POSTs stay on HTTP.
 * Gallery list / delete / reorder / set-primary use WS `client-member-rpc`.
 * Contract 7.3.0: `POST /profile/photos/primary` is also HTTP multipart.
 */
function isHttpOnlyPath(path: string, method?: string): boolean {
    const normalized = normalizeApiPath(path);
    const httpMethod = method?.toUpperCase();

    for (const exact of HTTP_ONLY_EXACT) {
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

function isPlatformSameOriginPath(path: string, base: string): boolean {
    if (path.startsWith('/api/')) {
        return true;
    }
    if (base.startsWith('/') && !base.startsWith('http')) {
        return true;
    }
    return false;
}

/** Resolve Core `/api/{rpcPath}` from absolute or relative URL; strip query. */
function toCoreRpcPath(absoluteOrRelativeUrl: string): string | null {
    try {
        const url = absoluteOrRelativeUrl.startsWith('http')
            ? new URL(absoluteOrRelativeUrl)
            : new URL(absoluteOrRelativeUrl, window.location.origin);
        const pathname = url.pathname;
        const marker = '/api/';
        const idx = pathname.indexOf(marker);
        if (idx === -1) {
            return null;
        }
        return pathname.slice(idx + marker.length).replace(/^\//, '');
    } catch {
        return null;
    }
}

function parseQueryParams(path: string): Record<string, unknown> {
    const qIndex = path.indexOf('?');
    if (qIndex === -1) {
        return {};
    }
    const params: Record<string, unknown> = {};
    const search = new URLSearchParams(path.slice(qIndex + 1));
    search.forEach((value, key) => {
        params[key] = value;
    });
    return params;
}

function coerceRpcBody(body: unknown): Record<string, unknown> {
    if (body === undefined || body === null || body === '') {
        return {};
    }
    if (typeof body === 'string') {
        try {
            const parsed = JSON.parse(body) as unknown;
            if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                return parsed as Record<string, unknown>;
            }
            return {};
        } catch {
            return {};
        }
    }
    if (typeof body === 'object' && !Array.isArray(body) && !(body instanceof FormData)) {
        return body as Record<string, unknown>;
    }
    return {};
}

function mapRpcFailureToApiError(error: unknown): never {
    if (error && typeof error === 'object' && (error as { name?: string }).name === 'RealtimeFetchError') {
        const rpcError = error as {
            message: string;
            errorCode?: string;
            status?: number;
            data?: unknown;
        };
        const status = typeof rpcError.status === 'number' ? rpcError.status : 422;
        const data = rpcError.data;
        const envelope = (data && typeof data === 'object' ? { ...data as object } : {}) as ApiEnvelope<unknown>;
        if (!envelope.message) {
            envelope.message = rpcError.message;
        }
        if (!envelope.code && rpcError.errorCode) {
            envelope.code = rpcError.errorCode;
        }
        throw buildApiError(envelope, status, extractApiErrorMessage(envelope));
    }
    throw error;
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}, base = CORE_API): Promise<T> {
    const { status, data } = await apiRequestWithStatus<T>(path, options, base);
    if (status === 204) {
        return undefined as T;
    }
    return data;
}

export type ApiResponseWithStatus<T> = {
    status: number;
    data: T;
};

/**
 * Like `apiRequest`, but returns HTTP status alongside the body so callers can
 * handle 202 Accepted (e.g. AI Match list generation) without treating it as an error.
 * Contract 5.0.0: Core product paths use WS `client-member-rpc` (queued until reconnect).
 */
export async function apiRequestWithStatus<T>(
    path: string,
    options: RequestOptions = {},
    base = CORE_API,
): Promise<ApiResponseWithStatus<T>> {
    if (!options.skipAuth) {
        await ensureAuthenticated();
    }

    const { headers: _ignoredHeaders, body, method, ...rest } = options;
    const isFormData = body instanceof FormData;
    const httpMethod = (method ?? 'GET').toUpperCase();

    if (!isPlatformSameOriginPath(path, base) && !isFormData) {
        const absolute = resolveUrl(path.split('?')[0] ?? path, base);
        // When path includes query, resolveUrl with base still works if we pass full path:
        const absoluteWithQuery = resolveUrl(path, base);
        const rpcPath = toCoreRpcPath(absoluteWithQuery) ?? toCoreRpcPath(absolute);
        if (rpcPath && !isHttpOnlyPath(rpcPath, httpMethod)) {
            try {
                const { memberRpcRequest } = await import('@/features/chat/realtime/fetch');
                const queryParams = parseQueryParams(path);
                const rpcParams =
                    httpMethod === 'GET' || httpMethod === 'HEAD' || httpMethod === 'DELETE'
                        ? queryParams
                        : { ...coerceRpcBody(body), ...queryParams };

                const result = await memberRpcRequest<T>(httpMethod, rpcPath, rpcParams);

                if (result.status >= 200 && result.status < 300) {
                    const raw = result.data as ApiEnvelope<T> & Record<string, unknown>;
                    if (raw && typeof raw === 'object' && raw.debug?.dumps?.length) {
                        debugHandler?.(raw.debug, raw.message || '');
                    }
                    return {
                        status: result.status,
                        data: unwrapPayload<T>(
                            (raw && typeof raw === 'object' ? raw : { data: raw }) as ApiEnvelope<T> & Record<string, unknown>,
                        ),
                    };
                }

                const envelope = (result.data && typeof result.data === 'object'
                    ? result.data
                    : { message: 'Request failed' }) as ApiEnvelope<unknown>;
                throw buildApiError(
                    envelope,
                    result.status,
                    extractApiErrorMessage(envelope),
                );
            } catch (error) {
                mapRpcFailureToApiError(error);
            }
        }
    }

    const url = resolveUrl(path, base);
    const requestBody = serializeDebugBody(body ?? undefined);

    const res = await tracedFetch(url, {
        ...rest,
        method: httpMethod,
        body,
        headers: {
            ...buildHeaders({ ...options, includeJsonContentType: !isFormData }, url),
            ...(options.headers as Record<string, string> | undefined),
        },
    }, { requestBody });

    const json = await parseJson<T>(res);

    if (res.status === 401 && !options.skipAuth && !options._authRetried) {
        setToken('');
        await ensureAuthenticated();
        return apiRequestWithStatus(path, { ...options, _authRetried: true }, base);
    }

    if (res.status >= 200 && res.status < 300) {
        if (json.debug?.dumps?.length) {
            debugHandler?.(json.debug, json.message || '');
        }

        return {
            status: res.status,
            data: unwrapPayload<T>(json),
        };
    }

    if (!res.ok || json.success === false) {
        const msg = extractApiErrorMessage(json);
        if (json.debug) {
            debugHandler?.(json.debug, msg);
        }
        throw buildApiError(json, res.status, msg);
    }

    return {
        status: res.status,
        data: unwrapPayload<T>(json),
    };
}

/** Multipart upload — never sets Content-Type so the browser can add the boundary. */
export async function apiUploadForm<T>(
    path: string,
    form: FormData,
    extraHeaders: Record<string, string> = {},
    base = CORE_API,
): Promise<T> {
    await ensureAuthenticated();

    const url = resolveUrl(path, base);
    const headers: Record<string, string> = {
        ...(buildHeaders({ includeJsonContentType: false, core: optionsCoreFromUrl(url) }, url) as Record<string, string>),
        ...extraHeaders,
    };
    delete headers['Content-Type'];

    const res = await tracedFetch(url, {
        method: 'POST',
        body: form,
        headers,
    }, { requestBody: serializeDebugBody(form) });

    const json = await parseJson<T>(res);

    if (res.status === 401) {
        setToken('');
        await ensureAuthenticated();
        return apiUploadForm(path, form, extraHeaders, base);
    }

    if (!res.ok || json.success === false) {
        const msg = extractApiErrorMessage(json);
        if (json.debug) {
            debugHandler?.(json.debug, msg);
        }
        throw buildApiError(json, res.status, msg);
    }

    return unwrapPayload<T>(json);
}

function optionsCoreFromUrl(url: string): boolean {
    return isCoreUrl(url);
}

export async function apiGet<T>(path: string, base?: string): Promise<T> {
    return apiRequest<T>(path, { method: 'GET' }, base ?? CORE_API);
}

export async function apiPost<T>(path: string, body?: unknown, base?: string): Promise<T> {
    return apiRequest<T>(path, {
        method: 'POST',
        body: body instanceof FormData ? body : JSON.stringify(body ?? {}),
    }, base ?? CORE_API);
}

export async function apiPut<T>(path: string, body?: unknown, base?: string): Promise<T> {
    return apiRequest<T>(path, {
        method: 'PUT',
        body: body instanceof FormData ? body : JSON.stringify(body ?? {}),
    }, base ?? CORE_API);
}

export async function apiPatch<T>(path: string, body?: unknown, base?: string): Promise<T> {
    return apiRequest<T>(path, {
        method: 'PATCH',
        body: JSON.stringify(body ?? {}),
    }, base ?? CORE_API);
}

export async function apiDelete<T>(path: string, base?: string): Promise<T> {
    return apiRequest<T>(path, { method: 'DELETE' }, base ?? CORE_API);
}

/** Authenticated binary fetch (e.g. Core chat media streams). */
export async function apiFetchBlob(path: string, base = CORE_API): Promise<Blob> {
    await ensureAuthenticated();

    const url = resolveUrl(path, base);
    const res = await tracedFetch(url, {
        method: 'GET',
        headers: buildHeaders({ includeJsonContentType: false }, url),
    });

    if (res.status === 401) {
        setToken('');
        await ensureAuthenticated();
        return apiFetchBlob(path, base);
    }

    if (!res.ok) {
        throw new ApiError('دریافت فایل ناموفق بود.', res.status);
    }

    return res.blob();
}

export async function streamResponseToBlob(
    res: Response,
    onProgress?: (ratio: number) => void,
): Promise<Blob> {
    const total = Number(res.headers.get('Content-Length')) || 0;
    if (!res.body || !total || !onProgress) {
        return res.blob();
    }
    const reader = res.body.getReader();
    const chunks: BlobPart[] = [];
    let received = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) {
            break;
        }
        if (value) {
            chunks.push(value);
            received += value.length;
            onProgress(Math.min(1, received / total));
        }
    }
    return new Blob(chunks);
}

export async function apiFetchBlobWithProgress(
    path: string,
    base = CORE_API,
    onProgress?: (ratio: number) => void,
    signal?: AbortSignal,
): Promise<Blob> {
    await ensureAuthenticated();

    const url = resolveUrl(path, base);
    const res = await tracedFetch(url, {
        method: 'GET',
        headers: buildHeaders({ includeJsonContentType: false }, url),
        signal,
    });

    if (res.status === 401) {
        setToken('');
        await ensureAuthenticated();
        return apiFetchBlobWithProgress(path, base, onProgress, signal);
    }

    if (!res.ok) {
        throw new ApiError('دریافت فایل ناموفق بود.', res.status);
    }

    return streamResponseToBlob(res, onProgress);
}
