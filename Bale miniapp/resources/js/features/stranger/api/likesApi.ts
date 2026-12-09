import { apiGet, apiPost } from '@/platform/api/client';
import { mapCoreProfile } from '@/platform/api/coreMappers';
import type { UserProfile } from '@/platform/api/types';
import { isFeatureDisabledError } from '@/platform/errors/featureDisabled';

export interface LikesMeta {
    send_coins: number;
    unlock_coins: number;
    received_visible_count: number;
    received_locked_count: number;
}

export interface LikeReceivedItem {
    like_id: number;
    unlocked: boolean;
    matched: boolean;
    created_at?: string | null;
    unlocked_at?: string | null;
    chat_session_id?: number | null;
    has_direct_chat?: boolean;
    context: 'LikeReceived' | 'LikeUnlocked';
    profile: UserProfile;
}

export interface LikesReceivedResponse {
    items: LikeReceivedItem[];
    unlock_coins: number;
    send_coins: number;
}

export interface LikeResult {
    like_id: number;
    liked_user_id: number;
    matched: boolean;
    already_chatting: boolean;
    chat_session_id?: number | null;
    balance: number;
}

export interface LikeUnlockResult {
    item: LikeReceivedItem;
    balance: number;
}

function mapLikeItem(raw: Record<string, unknown>): LikeReceivedItem {
    const profileRaw = (raw.profile && typeof raw.profile === 'object'
        ? raw.profile
        : {}) as Record<string, unknown>;
    const profile = mapCoreProfile(profileRaw);
    if (profile.user_id == null && typeof profileRaw.id === 'number') {
        profile.user_id = profileRaw.id;
    }

    return {
        like_id: Number(raw.like_id ?? 0),
        unlocked: Boolean(raw.unlocked),
        matched: Boolean(raw.matched),
        created_at: (raw.created_at as string | null | undefined) ?? null,
        unlocked_at: (raw.unlocked_at as string | null | undefined) ?? null,
        chat_session_id: raw.chat_session_id != null ? Number(raw.chat_session_id) : null,
        has_direct_chat: Boolean(raw.has_direct_chat),
        context: String(raw.context ?? 'LikeReceived') === 'LikeUnlocked'
            ? 'LikeUnlocked'
            : 'LikeReceived',
        profile,
    };
}

export async function fetchLikesMeta(): Promise<LikesMeta> {
    const raw = await apiGet<Record<string, unknown>>('/likes/meta');
    return {
        send_coins: Math.max(0, Number(raw.send_coins ?? 0)),
        unlock_coins: Math.max(0, Number(raw.unlock_coins ?? 0)),
        received_visible_count: Math.max(0, Number(raw.received_visible_count ?? 0)),
        received_locked_count: Math.max(0, Number(raw.received_locked_count ?? 0)),
    };
}

export async function fetchLikesReceived(): Promise<LikesReceivedResponse> {
    const raw = await apiGet<Record<string, unknown>>('/likes/received');
    const itemsRaw = Array.isArray(raw.items) ? raw.items : [];
    return {
        items: itemsRaw
            .filter((row): row is Record<string, unknown> => Boolean(row) && typeof row === 'object')
            .map((row) => mapLikeItem(row)),
        unlock_coins: Math.max(0, Number(raw.unlock_coins ?? 0)),
        send_coins: Math.max(0, Number(raw.send_coins ?? 0)),
    };
}

export async function sendLike(userId: number): Promise<LikeResult> {
    const raw = await apiPost<Record<string, unknown>>('/likes', { user_id: userId });
    return {
        like_id: Number(raw.like_id ?? 0),
        liked_user_id: Number(raw.liked_user_id ?? userId),
        matched: Boolean(raw.matched),
        already_chatting: Boolean(raw.already_chatting),
        chat_session_id: raw.chat_session_id != null ? Number(raw.chat_session_id) : null,
        balance: Number(raw.balance ?? 0),
    };
}

export async function unlockLike(likeId: number): Promise<LikeUnlockResult> {
    const raw = await apiPost<Record<string, unknown>>('/likes/unlock', { like_id: likeId });
    const itemRaw = (raw.item && typeof raw.item === 'object'
        ? raw.item
        : {}) as Record<string, unknown>;
    return {
        item: mapLikeItem(itemRaw),
        balance: Number(raw.balance ?? 0),
    };
}

export function isLikesFeatureDisabledError(err: unknown): boolean {
    if (!isFeatureDisabledError(err)) {
        return false;
    }
    const params = (err as { data?: { params?: { feature?: string } } }).data?.params;
    return !params?.feature || params.feature === 'likes';
}
