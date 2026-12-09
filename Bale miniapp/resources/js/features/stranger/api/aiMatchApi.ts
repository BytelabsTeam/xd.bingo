import { apiGet, apiRequestWithStatus } from '@/platform/api/client';
import { AI_MATCH_API } from '@/platform/api/endpoints';
import {
    clearListCache,
    getListCache,
    isListPayloadExpired,
    LIST_CACHE_NS,
    putListCache,
} from '@/platform/lib/listCache';
import { getTelegramViewerId } from '@/platform/lib/viewerId';


/** Slim catalog picks on AI Match cards (contract 4.0.0+ / 6.0.0). Prefer `id` only. */
export interface AiMatchOwnTag {
    id: number;
    name: string;
    category?: string;
    /** Deprecated alias of `id` (contract 6.0.0). */
    tag_id?: number;
}

export interface AiMatchMeta {
    rank: number;
    match_score: number;
    photo_visible: boolean;
    unlocked: boolean;
    active_chat_backfill?: boolean;
}

export interface AiMatchPhoto {
    id?: number;
    url: string;
    sort_order?: number;
    is_primary?: boolean;
}

export interface AiMatchItem {
    id: number;
    display_name: string;
    gender: string;
    age: number | null;
    province: string;
    city: string;
    bio: string | null;
    /** Core v3.8.0 — present when Core includes AI profile texts on cards. */
    self_text?: string | null;
    desired_text?: string | null;
    avatar_url?: string | null;
    photos?: AiMatchPhoto[];
    primary_photo_url?: string | null;
    verification_status: string;
    /** Slim catalog picks (contract 4.0.0+). */
    own_tags?: AiMatchOwnTag[];
    ai_match: AiMatchMeta;
}

export interface AiMatchListResponse {
    period_id: string;
    expires_at: string;
    unlock_profile_coins: number;
    first_period_free?: boolean;
    items: AiMatchItem[];
}

export interface AiMatchListAccepted {
    period_id: string;
    expires_at: string;
    status: 'generating';
    poll_after_ms: number;
}

/** Live period metadata from GET /ai-match/meta (contract 2.16.0). */
export interface AiMatchListMeta {
    period_id: string;
    expires_at: string;
    refresh_in_seconds?: number;
    list_size?: number;
    unlock_profile_coins: number;
    first_period_free?: boolean;
}

export interface AiMatchUnlockResponse {
    profile: AiMatchItem;
    /** Core contract 2.19.0 field */
    balance?: number;
    /** Legacy alias — do not rely on Core returning this */
    coin_balance?: number;
}

type AiMatchListListener = (list: AiMatchListResponse) => void;
const listListeners = new Set<AiMatchListListener>();

export const AI_MATCH_INTRO_SEEN_KEY = 'ai_matches_intro_seen';

let prehydratedList: AiMatchListResponse | null = null;

/** Synchronous cache from bootstrap pre-hydrate (before IndexedDB round-trip in SparklesScreen). */
export function getPrehydratedAiMatchList(): AiMatchListResponse | null {
    if (!prehydratedList || isListPayloadExpired(prehydratedList.expires_at)) {
        if (prehydratedList && isListPayloadExpired(prehydratedList.expires_at)) {
            prehydratedList = null;
        }
        return null;
    }
    return prehydratedList;
}

function setPrehydratedAiMatchList(list: AiMatchListResponse | null): void {
    prehydratedList = list;
}

/** Keep in-memory prehydrate aligned after local cache writes. */
export function rememberAiMatchList(list: AiMatchListResponse): void {
    setPrehydratedAiMatchList(list);
}

/** Drop in-memory AI Match prehydrate (e.g. after tag restart). */
export function clearPrehydratedAiMatchList(): void {
    setPrehydratedAiMatchList(null);
}

/**
 * Clear AI Match IndexedDB + in-memory prehydrate for the current viewer.
 * Call after tag restart so old-tag matches cannot survive.
 */
export async function clearAiMatchClientCache(): Promise<void> {
    clearPrehydratedAiMatchList();
    const viewerId = getTelegramViewerId();
    if (viewerId) {
        await clearListCache(viewerId, LIST_CACHE_NS.aiMatch);
    }
}

/** Clear both Discovery and AI Match list caches + AI Match prehydrate. */
export async function clearViewerListCaches(): Promise<void> {
    clearPrehydratedAiMatchList();
    const viewerId = getTelegramViewerId();
    if (viewerId) {
        await clearListCache(viewerId);
    }
}

/** Pre-load AI Match list from IndexedDB at bootstrap when intro was already dismissed. */
export async function hydrateAiMatchFromCache(): Promise<boolean> {
    if (typeof localStorage !== 'undefined' && !localStorage.getItem(AI_MATCH_INTRO_SEEN_KEY)) {
        return false;
    }

    const viewerId = getTelegramViewerId();
    if (!viewerId) {
        return false;
    }

    const cached = await getListCache<AiMatchListResponse>(viewerId, LIST_CACHE_NS.aiMatch);
    if (!cached) {
        return false;
    }

    setPrehydratedAiMatchList(cached);
    emitAiMatchList(cached);
    return true;
}

/** Locked photo when Core has not granted free visibility and member has not unlocked. */
export function isAiMatchPhotoLocked(meta: AiMatchMeta): boolean {
    return !meta.photo_visible && !meta.unlocked;
}

/** Open profile without paying when unlocked or free-slot (`photo_visible`, contract 2.17.2). */
export function canOpenAiMatchWithoutUnlock(meta: AiMatchMeta): boolean {
    return meta.unlocked || meta.photo_visible;
}

export function resolveUnlockBalance(result: AiMatchUnlockResponse): number | undefined {
    if (result.balance !== undefined) {
        return result.balance;
    }
    return result.coin_balance;
}

/** Fresh API list is always source of truth over IndexedDB cache. */
export function reconcileAiMatchList(
    _cached: AiMatchListResponse | null,
    fresh: AiMatchListResponse,
): AiMatchListResponse {
    return fresh;
}

export function hasAiMatchUnlockChanges(
    cached: AiMatchListResponse | null,
    fresh: AiMatchListResponse,
): boolean {
    if (!cached || cached.period_id !== fresh.period_id) {
        return false;
    }

    const cachedById = new Map(cached.items.map((item) => [item.id, item]));

    for (const item of fresh.items) {
        const previous = cachedById.get(item.id);
        if (!previous) {
            continue;
        }

        if (!previous.ai_match.unlocked && item.ai_match.unlocked) {
            return true;
        }

        if (!previous.ai_match.photo_visible && item.ai_match.photo_visible) {
            return true;
        }

        const wasLocked = isAiMatchPhotoLocked(previous.ai_match);
        const nowOpen = canOpenAiMatchWithoutUnlock(item.ai_match);
        if (wasLocked && nowOpen) {
            return true;
        }
    }

    return false;
}

export function subscribeAiMatchList(listener: AiMatchListListener): () => void {
    listListeners.add(listener);
    return () => {
        listListeners.delete(listener);
    };
}

function emitAiMatchList(list: AiMatchListResponse): void {
    listListeners.forEach((listener) => {
        listener(list);
    });
}

export async function fetchAiMatchMeta(): Promise<AiMatchListMeta> {
    return apiGet<AiMatchListMeta>('/meta', AI_MATCH_API);
}

export async function fetchAiMatchListUntilReady(
    onGenerating?: () => void,
): Promise<AiMatchListResponse> {
    const { status, data } = await apiRequestWithStatus<AiMatchListResponse | AiMatchListAccepted>(
        '/list',
        { method: 'GET' },
        AI_MATCH_API,
    );

    if (status === 200) {
        return data as AiMatchListResponse;
    }

    if (status === 202) {
        onGenerating?.();
        const { waitForAiMatchListUpdated } = await import('@/features/chat/realtime/fetch');
        return waitForAiMatchListUpdated<AiMatchListResponse>();
    }

    throw new Error(`Unexpected AI Match list status: ${status}`);
}

/** Background sync: fetch list from Core, reconcile with cache, persist, notify subscribers. */
export async function refreshAiMatchListCache(): Promise<AiMatchListResponse | null> {
    try {
        const viewerId = getTelegramViewerId();
        const cached = viewerId
            ? await getListCache<AiMatchListResponse>(viewerId, LIST_CACHE_NS.aiMatch)
            : null;
        const fresh = await fetchAiMatchListUntilReady();
        const reconciled = reconcileAiMatchList(cached, fresh);

        if (viewerId && reconciled.expires_at) {
            await putListCache(viewerId, LIST_CACHE_NS.aiMatch, reconciled, reconciled.expires_at);
        }

        setPrehydratedAiMatchList(reconciled);
        emitAiMatchList(reconciled);
        return reconciled;
    } catch {
        return null;
    }
}
