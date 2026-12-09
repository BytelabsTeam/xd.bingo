import { apiGet, apiPost } from '@/platform/api/client';
import { mapCoreProfile } from '@/platform/api/coreMappers';
import type { UserProfile } from '@/platform/api/types';
import { isFeatureDisabledError } from '@/platform/errors/featureDisabled';

export interface ProfileViewsMeta {
    unlock_coins: number;
    received_visible_count: number;
    received_locked_count: number;
}

export interface ProfileViewReceivedItem {
    profile_view_id: number;
    unlocked: boolean;
    created_at?: string | null;
    last_viewed_at?: string | null;
    unlocked_at?: string | null;
    chat_session_id?: number | null;
    has_direct_chat?: boolean;
    context: 'ProfileViewReceived' | 'ProfileViewUnlocked';
    profile: UserProfile;
}

export interface ProfileViewsReceivedResponse {
    items: ProfileViewReceivedItem[];
    unlock_coins: number;
}

export interface ProfileViewRecordResult {
    profile_view_id: number;
    viewed_user_id: number;
    created: boolean;
    last_viewed_at: string | null;
}

export interface ProfileViewUnlockResult {
    item: ProfileViewReceivedItem;
    balance: number;
}

function mapProfileViewItem(raw: Record<string, unknown>): ProfileViewReceivedItem {
    const profileRaw = (raw.profile && typeof raw.profile === 'object'
        ? raw.profile
        : {}) as Record<string, unknown>;
    const profile = mapCoreProfile(profileRaw);
    if (profile.user_id == null && typeof profileRaw.id === 'number') {
        profile.user_id = profileRaw.id;
    }

    return {
        profile_view_id: Number(raw.profile_view_id ?? 0),
        unlocked: Boolean(raw.unlocked),
        created_at: (raw.created_at as string | null | undefined) ?? null,
        last_viewed_at: (raw.last_viewed_at as string | null | undefined) ?? null,
        unlocked_at: (raw.unlocked_at as string | null | undefined) ?? null,
        chat_session_id: raw.chat_session_id != null ? Number(raw.chat_session_id) : null,
        has_direct_chat: Boolean(raw.has_direct_chat),
        context: String(raw.context ?? 'ProfileViewReceived') === 'ProfileViewUnlocked'
            ? 'ProfileViewUnlocked'
            : 'ProfileViewReceived',
        profile,
    };
}

export async function fetchProfileViewsMeta(): Promise<ProfileViewsMeta> {
    const raw = await apiGet<Record<string, unknown>>('/profile-views/meta');
    return {
        unlock_coins: Math.max(0, Number(raw.unlock_coins ?? 0)),
        received_visible_count: Math.max(0, Number(raw.received_visible_count ?? 0)),
        received_locked_count: Math.max(0, Number(raw.received_locked_count ?? 0)),
    };
}

export async function fetchProfileViewsReceived(): Promise<ProfileViewsReceivedResponse> {
    const raw = await apiGet<Record<string, unknown>>('/profile-views/received');
    const itemsRaw = Array.isArray(raw.items) ? raw.items : [];
    return {
        items: itemsRaw
            .filter((row): row is Record<string, unknown> => Boolean(row) && typeof row === 'object')
            .map((row) => mapProfileViewItem(row)),
        unlock_coins: Math.max(0, Number(raw.unlock_coins ?? 0)),
    };
}

export async function recordProfileView(userId: number): Promise<ProfileViewRecordResult> {
    const raw = await apiPost<Record<string, unknown>>('/profile-views', { user_id: userId });
    return {
        profile_view_id: Number(raw.profile_view_id ?? 0),
        viewed_user_id: Number(raw.viewed_user_id ?? userId),
        created: Boolean(raw.created),
        last_viewed_at: (raw.last_viewed_at as string | null | undefined) ?? null,
    };
}

export async function unlockProfileView(profileViewId: number): Promise<ProfileViewUnlockResult> {
    const raw = await apiPost<Record<string, unknown>>('/profile-views/unlock', {
        profile_view_id: profileViewId,
    });
    const itemRaw = (raw.item && typeof raw.item === 'object'
        ? raw.item
        : {}) as Record<string, unknown>;
    return {
        item: mapProfileViewItem(itemRaw),
        balance: Number(raw.balance ?? 0),
    };
}

export function isProfileViewsFeatureDisabledError(err: unknown): boolean {
    if (!isFeatureDisabledError(err)) {
        return false;
    }
    const params = (err as { data?: { params?: { feature?: string } } }).data?.params;
    return !params?.feature || params.feature === 'profile_views';
}
