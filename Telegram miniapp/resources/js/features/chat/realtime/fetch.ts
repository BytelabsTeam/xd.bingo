import type { ChatInboxItem, ChatMessage, PaginatedMessages } from '../types';

const FETCH_TIMEOUT_MS = 2_500;

type PendingEntry = {
    resolve: (payload: unknown) => void;
    reject: (error: Error) => void;
    timer: ReturnType<typeof setTimeout>;
};

const pending = new Map<string, PendingEntry>();

export class RealtimeFetchError extends Error {
    constructor(
        message: string,
        public readonly errorCode?: string,
    ) {
        super(message);
        this.name = 'RealtimeFetchError';
    }
}

export function createRequestId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `req-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export function waitForFetchResponse<T>(requestId: string, timeoutMs = FETCH_TIMEOUT_MS): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        const timer = setTimeout(() => {
            pending.delete(requestId);
            reject(new RealtimeFetchError('Realtime fetch timed out'));
        }, timeoutMs);

        pending.set(requestId, {
            resolve: (payload) => resolve(payload as T),
            reject,
            timer,
        });
    });
}

export function settleFetchSuccess(requestId: string | undefined, payload: unknown): void {
    if (!requestId) {
        return;
    }

    const entry = pending.get(requestId);
    if (!entry) {
        return;
    }

    clearTimeout(entry.timer);
    pending.delete(requestId);
    entry.resolve(payload);
}

export function settleFetchFailure(payload: {
    request_id?: string;
    error_code?: string;
    message?: string;
}): void {
    const requestId = payload.request_id;
    if (!requestId) {
        return;
    }

    const entry = pending.get(requestId);
    if (!entry) {
        return;
    }

    clearTimeout(entry.timer);
    pending.delete(requestId);
    entry.reject(
        new RealtimeFetchError(
            payload.message ?? 'Realtime fetch failed',
            payload.error_code,
        ),
    );
}

export function cancelFetchRequest(requestId: string): void {
    const entry = pending.get(requestId);
    if (!entry) {
        return;
    }

    clearTimeout(entry.timer);
    pending.delete(requestId);
    entry.reject(new RealtimeFetchError('Realtime fetch cancelled'));
}

export type ChatInboxFetchedPayload = {
    request_id: string;
    data?: ChatInboxItem[];
    meta?: { current_page?: number; last_page?: number; total?: number };
};

export type ChatMessagesFetchedPayload = PaginatedMessages & {
    request_id: string;
};

export type ChatMessagesDeletedFetchedPayload = {
    request_id: string;
    since: number;
    next_since: number;
    deletions: Array<{
        message_id: number | null;
        client_message_id: string | null;
        deleted_at_ms: number;
    }>;
};

export type ChatMessagesEditedFetchedPayload = {
    request_id: string;
    since: number;
    next_since: number;
    edits: Array<{
        message_id: number | null;
        client_message_id: string | null;
        body: string;
        edited_at_ms: number;
    }>;
};

export type ChatFetchFailedPayload = {
    request_id: string;
    error_code: string;
    message: string;
};

export type MemberRpcSucceededPayload = {
    request_id: string;
    method: string;
    path: string;
    status: number;
    body: unknown;
};

export type MemberRpcFailedPayload = {
    request_id?: string;
    method?: string;
    path?: string;
    status?: number;
    error_code: string;
    message: string;
    body?: unknown;
};

export type MemberBootstrapSliceFetchedPayload = {
    request_id: string;
    slice: string;
    data: unknown;
};

const MEMBER_RPC_TIMEOUT_MS = 45_000;
const AI_MATCH_LIST_WAIT_MS = 120_000;

export function settleMemberRpcFailure(payload: MemberRpcFailedPayload): void {
    const requestId = payload.request_id;
    if (!requestId) {
        return;
    }

    const entry = pending.get(requestId);
    if (!entry) {
        return;
    }

    clearTimeout(entry.timer);
    pending.delete(requestId);

    const error = new RealtimeFetchError(
        payload.message ?? 'Member RPC failed',
        payload.error_code,
    ) as RealtimeFetchError & { status: number; data: unknown };
    error.status = payload.status ?? 422;
    error.data = payload.body;

    entry.reject(error);
}

export async function memberRpcRequest<T = unknown>(
    method: string,
    path: string,
    params?: Record<string, unknown>,
): Promise<{ status: number; data: T }> {
    const { whisperMemberRpc, waitForUserChannelWhisper } = await import('./fetchCommands');
    const { waitUntilMemberRpcReady } = await import('./memberRpcReady');

    for (;;) {
        await waitUntilMemberRpcReady();
        await waitForUserChannelWhisper();

        const requestId = createRequestId();
        const pendingPromise = waitForFetchResponse<MemberRpcSucceededPayload>(
            requestId,
            MEMBER_RPC_TIMEOUT_MS,
        );

        if (
            !whisperMemberRpc({
                request_id: requestId,
                method,
                path: path.replace(/^\//, ''),
                params: params ?? {},
                platform: 'telegram',
            })
        ) {
            cancelFetchRequest(requestId);
            void pendingPromise.catch(() => undefined);
            continue;
        }

        const payload = await pendingPromise;

        return {
            status: payload.status,
            data: payload.body as T,
        };
    }
}

export async function bootstrapSliceRequest<T = unknown>(
    slice: 'profile' | 'subscription' | 'entitlements' | 'remaining_quotas' | 'likes' | 'profile_views' | 'realtime',
): Promise<T> {
    const { whisperBootstrapSlice, waitForUserChannelWhisper } = await import('./fetchCommands');
    const { waitUntilMemberRpcReady } = await import('./memberRpcReady');

    for (;;) {
        await waitUntilMemberRpcReady();
        await waitForUserChannelWhisper();

        const requestId = createRequestId();
        const pendingPromise = waitForFetchResponse<MemberBootstrapSliceFetchedPayload>(
            requestId,
            MEMBER_RPC_TIMEOUT_MS,
        );

        if (!whisperBootstrapSlice(slice, { request_id: requestId })) {
            cancelFetchRequest(requestId);
            void pendingPromise.catch(() => undefined);
            continue;
        }

        const payload = await pendingPromise;

        return payload.data as T;
    }
}

/** Correlated waiters for .AiMatchListUpdated (settled from realtimeController). */
const aiMatchWaiters = new Set<string>();

export function registerAiMatchListWaiter(): string {
    const requestId = createRequestId();
    aiMatchWaiters.add(requestId);

    return requestId;
}

export function settleAiMatchListUpdated(payload: unknown): void {
    for (const requestId of aiMatchWaiters) {
        settleFetchSuccess(requestId, payload);
    }
    aiMatchWaiters.clear();
}

export function unregisterAiMatchListWaiter(requestId: string): void {
    aiMatchWaiters.delete(requestId);
}

export async function waitForAiMatchListUpdated<T = unknown>(): Promise<T> {
    const requestId = registerAiMatchListWaiter();
    try {
        return await waitForFetchResponse<T>(requestId, AI_MATCH_LIST_WAIT_MS);
    } catch (error) {
        unregisterAiMatchListWaiter(requestId);
        throw error;
    }
}
