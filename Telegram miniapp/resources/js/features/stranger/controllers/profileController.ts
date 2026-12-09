import { useChatStore } from '@/features/chat/state/chatStore';
import { apiDelete, apiGet, apiPost } from '@/platform/api/client';
import { mapBlockedUsers, mapCoreProfile } from '@/platform/api/coreMappers';
import { AI_MATCH_API } from '@/platform/api/endpoints';
import { setAdminUser, setBetaUser } from '@/platform/debug/debugFlags';
import { errorCode, errorMessage } from '@/platform/errors/userError';
import {
    dedupeProfileFetch,
    getProfileViewCache,
    isProfileViewCacheFresh,
    putProfileViewCache,
} from '@/platform/lib/profileViewCache';
import type { UserListItem, UserProfile } from '@/platform/api/types';
import type { AiMatchItem } from '../api/aiMatchApi';
import {
    buildReportReason,
    canSubmitReport,
    type ReportReasonId,
} from '../data/reportReasons';
import { getDeletedAvatarUrl } from '../helpers';
import { saveDiscoveryScrollIfActive } from '../helpers/gridDiscoveryScroll';
import type { ExtendedProfile } from '../state/strangerStore';
import { useStrangerStore } from '../state/strangerStore';
import { showScreen } from './navigationController';
import { loadUsersPage } from './usersController';

function recordViewOfOpenedProfile(userId: number): void {
    void import('./profileViewsController').then((m) => {
        m.maybeRecordProfileView(userId);
    });
}

const DELETED_ACCOUNT_DISPLAY_NAME = 'حساب حذف شده';

/** Own tags already travel on PublicProfile / GET /profile — prefer seeds that have them. */
function profileHasOwnTags(profile: UserProfile | null | undefined): boolean {
    return (profile?.own_tags?.length ?? 0) > 0;
}

function asExtendedProfile(profile: UserProfile, userId: number): ExtendedProfile {
    return {
        ...profile,
        user_id: profile.user_id ?? userId,
        chat_session: profile.chat_session_id
            ? { session_id: profile.chat_session_id }
            : (profile as ExtendedProfile).chat_session ?? null,
    } as ExtendedProfile;
}

/** Pick the richest seed: own_tags PublicProfile beats a tag-less discovery card. */
function pickRichestSeed(candidates: ExtendedProfile[]): ExtendedProfile | null {
    if (candidates.length === 0) {
        return null;
    }
    return candidates.find(profileHasOwnTags) ?? candidates[0];
}

function maybeSaveGridScrollBeforeProfile(): void {
    saveDiscoveryScrollIfActive();
}

function syncChatBlockStatus(
    userId: number,
    blockStatus: { is_blocked_by_me: boolean; is_blocked_by_them?: boolean },
): void {
    const chatStore = useChatStore.getState();
    const patched = new Set<number>();
    const freeze = Boolean(blockStatus.is_blocked_by_me || blockStatus.is_blocked_by_them);

    for (const session of Object.values(chatStore.sessions)) {
        if (session.partner?.id !== userId) {
            continue;
        }
        patched.add(session.id);
        chatStore.setSession({
            ...session,
            status: freeze ? 'Ended' : session.status,
            block_status: {
                ...session.block_status,
                ...blockStatus,
            },
        });
    }

    // Blocking from the inbox (or a profile) happens before the thread is ever
    // opened, so seed the session from the inbox row — otherwise the block is
    // forgotten and the chat screen still lets you send messages.
    for (const row of chatStore.inbox) {
        if (row.partner?.id !== userId || patched.has(row.session_id)) {
            continue;
        }
        chatStore.setSession({
            id: row.session_id,
            product_line: row.product_line,
            partner: row.partner,
            matched_via_like: Boolean(row.matched_via_like),
            status: freeze ? 'Ended' : undefined,
            block_status: { ...blockStatus },
        });
    }
}

function listItemToExtendedProfile(item: UserListItem): ExtendedProfile {
    return asExtendedProfile(item, item.user_id ?? 0);
}

function findProfileSeed(userId: number): ExtendedProfile | null {
    const store = useStrangerStore.getState();
    const candidates: ExtendedProfile[] = [];

    if (store.currentProfile?.user_id === userId) {
        candidates.push(store.currentProfile);
    }

    const fromUsers = store.users.find((user) => user.user_id === userId);
    if (fromUsers) {
        candidates.push(listItemToExtendedProfile(fromUsers));
    }

    // Likes list cards are full PublicProfiles and already include own_tags —
    // use them so we do not wait on a second paint after GET /profile/{id}.
    const fromLike = store.likesList.find((item) => item.profile.user_id === userId)?.profile;
    if (fromLike) {
        candidates.push(asExtendedProfile(fromLike, userId));
    }

    return pickRichestSeed(candidates);
}

function resolveProfileForView(
    userId: number,
    explicitSeed?: UserProfile | null,
): ExtendedProfile | null {
    const candidates: ExtendedProfile[] = [];

    if (explicitSeed) {
        candidates.push(asExtendedProfile(explicitSeed, userId));
    }

    const cached = getProfileViewCache(userId);
    if (cached) {
        candidates.push(asExtendedProfile(cached, userId));
    }

    const fromLists = findProfileSeed(userId);
    if (fromLists) {
        candidates.push(fromLists);
    }

    return pickRichestSeed(candidates);
}

function applyBlockStatusFromRaw(profile: ExtendedProfile, raw: Record<string, unknown>): void {
    if (raw.is_blocked_by_me == null && raw.blocked_by_me == null) {
        return;
    }

    profile.block_status = {
        is_blocked_by_me: Boolean(raw.is_blocked_by_me ?? raw.blocked_by_me),
        is_blocked_by_them: Boolean(raw.is_blocked_by_them ?? raw.blocked_by_them),
    };
}

function aiMatchItemToExtendedProfile(item: AiMatchItem): ExtendedProfile {
    const ownTags = (item.own_tags ?? []).map((tag) => {
        const id = Number(tag.id ?? 0) || 0;
        return {
            id,
            name: String(tag.name ?? '').trim(),
            category: String(tag.category ?? ''),
            // Contract 6.0.0: static catalog — tag_id === id (deprecated alias).
            tag_id: id,
        };
    }).filter((tag) => tag.name);

    return {
        user_id: item.id,
        display_name: item.display_name,
        gender: item.gender,
        gender_label: item.gender,
        has_gender_selected: Boolean(item.gender),
        avatar_url: item.avatar_url ?? item.primary_photo_url ?? item.photos?.[0]?.url ?? undefined,
        has_custom_avatar: Boolean(item.avatar_url || item.photos?.length),
        age: item.age ?? undefined,
        province: item.province ? { name_fa: item.province, name_en: '' } : undefined,
        city: item.city ? { name_fa: item.city, name_en: '' } : undefined,
        bio: item.bio,
        self_text: item.self_text ?? null,
        desired_text: item.desired_text ?? null,
        own_tags: ownTags.length > 0 ? ownTags : undefined,
        photos: item.photos?.map((photo, index) => ({
            id: photo.id ?? index,
            url: photo.url,
            sort_order: photo.sort_order ?? index,
            is_primary: Boolean(photo.is_primary),
            face_detected: null,
            analysis_pending: false,
        })),
        is_verified: item.verification_status === 'Verified',
    };
}

async function fetchProfileById(userId: number): Promise<ExtendedProfile> {
    return dedupeProfileFetch(userId, async () => {
        const raw = await apiGet<Record<string, unknown>>(`/profile/${userId}`);
        const profile = mapCoreProfile(raw, userId) as ExtendedProfile;

        if (!profile.user_id) {
            profile.user_id = userId;
        }

        profile.chat_session = profile.chat_session_id
            ? { session_id: profile.chat_session_id }
            : null;

        applyBlockStatusFromRaw(profile, raw);
        if (typeof profile.liked === 'boolean') {
            useStrangerStore.getState().setLikeStatus(userId, profile.liked);
        }
        putProfileViewCache(userId, profile);
        return profile;
    });
}

/**
 * Full own ProfileResource (nested location, bio, own_tags, tag-restart).
 * Preferred after slim bootstrap (contract 3.0.0) for hub / edit / tag-restart.
 */
export async function fetchOwnProfile(): Promise<ExtendedProfile> {
    return dedupeProfileFetch('own', async () => {
        const raw = await apiGet<Record<string, unknown>>('/profile');
        const profile = mapCoreProfile(raw) as ExtendedProfile;
        const userId = profile.user_id;
        if (userId) {
            putProfileViewCache(userId, profile);
        }
        if (typeof profile.is_beta === 'boolean') {
            setBetaUser(profile.is_beta);
        }
        if (typeof profile.is_admin === 'boolean') {
            setAdminUser(profile.is_admin);
        }
        return profile;
    });
}

/** Keep Break / Boost when a GET /profile payload omits them (or race with bootstrap). */
function mergeOwnCachedProfile(next: UserProfile, prev: UserProfile | null | undefined): UserProfile {
    const prevBoost = prev?.boost_expires_at ?? null;
    const nextBoost = next.boost_expires_at;
    let boostExpiresAt: string | null | undefined;
    if (nextBoost === undefined) {
        boostExpiresAt = prevBoost;
    } else if (nextBoost === null) {
        // Stale forever profile cache used to send null and wipe a live local boost.
        const prevStillActive = Boolean(
            prevBoost && Number.isFinite(Date.parse(prevBoost)) && Date.parse(prevBoost) > Date.now(),
        );
        boostExpiresAt = prevStillActive ? prevBoost : null;
    } else {
        const nextMs = Date.parse(nextBoost);
        const prevMs = prevBoost ? Date.parse(prevBoost) : NaN;
        // Prefer the later expiry if both look valid (covers race with stale cache).
        if (
            Number.isFinite(prevMs)
            && prevMs > Date.now()
            && Number.isFinite(nextMs)
            && prevMs > nextMs
        ) {
            boostExpiresAt = prevBoost;
        } else {
            boostExpiresAt = nextBoost;
        }
    }

    return {
        ...next,
        break_enabled: typeof next.break_enabled === 'boolean'
            ? next.break_enabled
            : prev?.break_enabled,
        boost_expires_at: boostExpiresAt ?? null,
    };
}

function setOwnCachedProfile(next: UserProfile): void {
    const store = useStrangerStore.getState();
    store.setCachedProfile(mergeOwnCachedProfile(next, store.cachedProfile));
}

/** Apply own-profile payload into `cachedProfile` without dropping Break / Boost. */
export function applyOwnCachedProfile(next: UserProfile): void {
    setOwnCachedProfile(next);
    if (typeof next.primary_face_ready === 'boolean') {
        useStrangerStore.getState().setPrimaryFaceReady(next.primary_face_ready);
    }
}

async function fetchAiMatchProfileById(userId: number): Promise<ExtendedProfile> {
    return dedupeProfileFetch(`ai-match:${userId}`, async () => {
        const raw = await apiGet<Record<string, unknown>>(`/profile/${userId}`, AI_MATCH_API);
        const profile = mapCoreProfile(raw, userId) as ExtendedProfile;

        if (!profile.user_id) {
            profile.user_id = userId;
        }

        applyBlockStatusFromRaw(profile, raw);
        return profile;
    });
}

/** Background refresh for the profile hub — no navigation or skeleton. */
export async function refreshMyCachedProfile(): Promise<void> {
    const store = useStrangerStore.getState();
    if (!store.cachedProfile?.user_id) {
        return;
    }

    try {
        const profile = await fetchOwnProfile();
        setOwnCachedProfile(profile);
    } catch {
        // Best-effort — keep showing the last known profile.
    }
}

export async function openMyProfile(): Promise<void> {
    const store = useStrangerStore.getState();
    const cached = store.cachedProfile;
    const userId = cached?.user_id;

    if (!userId) {
        store.showToast('پروفایل شما یافت نشد.', 'error');
        return;
    }

    store.setActiveBottomTab('profile');

    // Prefer a prior full GET /profile (view cache) so own_tags/bio are not missing
    // while slim bootstrap cachedProfile is still on screen.
    const viewCached = getProfileViewCache(userId);
    const paint = pickRichestSeed([
        ...(viewCached ? [asExtendedProfile(viewCached, userId)] : []),
        ...(cached ? [cached as ExtendedProfile] : []),
    ]);

    if (paint) {
        store.setCurrentProfile(paint);
        store.setProfileLoading(false);
    } else {
        store.setCurrentProfile(null);
        store.setProfileLoading(true);
    }

    showScreen('profile');

    // Full ProfileResource already lives on GET /profile — skip only when fresh
    // view-cache has displayable about-data.
    if (viewCached && isProfileViewCacheFresh(userId) && profileHasAboutData(viewCached)) {
        setOwnCachedProfile(viewCached);
        return;
    }

    try {
        const profile = await fetchOwnProfile();
        store.setCurrentProfile(profile);
        setOwnCachedProfile(profile);
    } catch (err) {
        if (!paint) {
            showScreen('users');
            throw err;
        }
    } finally {
        store.setProfileLoading(false);
    }
}

export type OpenProfileOptions = {
    /** PublicProfile already in hand (likes / member search) — includes own_tags. */
    seed?: UserProfile | null;
    /**
     * Discovery list open (contract 4.0.0+): paint list-card seed immediately, then
     * background-fetch PublicProfile and merge (own_tags from fetch when present, else seed).
     */
    source?: 'discovery';
};

/**
 * Merge a PublicProfile fetch onto a discovery (or other) seed.
 * Prefer non-empty fields from fetch; keep seed when fetch omits them.
 */
function mergeProfileFetchOntoSeed(
    seed: ExtendedProfile,
    fetched: ExtendedProfile,
): ExtendedProfile {
    return {
        ...seed,
        ...fetched,
        user_id: fetched.user_id || seed.user_id,
        own_tags: (fetched.own_tags?.length ?? 0) > 0 ? fetched.own_tags : seed.own_tags,
        self_text: fetched.self_text?.trim() ? fetched.self_text : seed.self_text,
        desired_text: fetched.desired_text?.trim() ? fetched.desired_text : seed.desired_text,
        bio: fetched.bio?.trim() ? fetched.bio : seed.bio,
        photos: (fetched.photos?.length ?? 0) > 0 ? fetched.photos : seed.photos,
        height: fetched.height !== undefined ? fetched.height : seed.height,
        presence: fetched.presence ?? seed.presence,
        block_status: fetched.block_status ?? seed.block_status,
        chat_session: fetched.chat_session ?? seed.chat_session,
        chat_session_id: fetched.chat_session_id !== undefined
            ? fetched.chat_session_id
            : seed.chat_session_id,
        has_chat: fetched.has_chat ?? seed.has_chat,
    };
}

function profileHasAboutData(profile: UserProfile | null | undefined): boolean {
    if (!profile) {
        return false;
    }
    if ((profile.own_tags?.length ?? 0) > 0) {
        return true;
    }
    if (profile.bio?.trim()) {
        return true;
    }
    if (profile.self_text?.trim()) {
        return true;
    }
    if (profile.desired_text?.trim()) {
        return true;
    }
    return false;
}

export async function openProfile(userId: number, options?: OpenProfileOptions): Promise<void> {
    const store = useStrangerStore.getState();
    const fromDiscovery = options?.source === 'discovery';
    const discoveryListSeed = fromDiscovery
        ? (() => {
            const item = store.users.find((user) => user.user_id === userId);
            return item ? listItemToExtendedProfile(item) : null;
        })()
        : null;
    const resolved = resolveProfileForView(userId, options?.seed);
    // Discovery cards may carry own_tags; PublicProfile also returns them (4.0.0+).
    // Always merge list seed under resolved so richer about-data survives either side.
    const seed = discoveryListSeed && resolved
        ? mergeProfileFetchOntoSeed(discoveryListSeed, resolved)
        : (discoveryListSeed ?? resolved);

    if (seed) {
        store.setCurrentProfile(seed);
        store.setProfileLoading(false);
    } else {
        store.setCurrentProfile(null);
        store.setProfileLoading(true);
    }

    maybeSaveGridScrollBeforeProfile();
    showScreen('profile');
    recordViewOfOpenedProfile(userId);

    // Skip GET only when a fresh view-cache already has displayable about-data.
    const viewCached = getProfileViewCache(userId);
    if (isProfileViewCacheFresh(userId) && viewCached && profileHasAboutData(viewCached)) {
        return;
    }

    try {
        const profile = await fetchProfileById(userId);
        if (fromDiscovery && seed) {
            store.setCurrentProfile(mergeProfileFetchOntoSeed(seed, profile));
        } else {
            store.setCurrentProfile(profile);
        }
    } catch (err) {
        if (!seed) {
            showScreen('users');
            throw err;
        }
    } finally {
        store.setProfileLoading(false);
    }
}

/**
 * Open a minimal profile for a chat partner whose account is deleted.
 * Uses local session data only — never hits Core GET /profile/{id}.
 */
export function openDeletedPartnerProfile(partner: {
    id?: number | null;
    display_name?: string | null;
}): void {
    const userId = partner.id;
    if (!userId) {
        return;
    }

    const store = useStrangerStore.getState();
    const stub: ExtendedProfile = {
        user_id: userId,
        display_name: DELETED_ACCOUNT_DISPLAY_NAME,
        avatar_url: getDeletedAvatarUrl(),
        account_status: 'Deleted',
        photos: [],
        bio: null,
        self_text: null,
        desired_text: null,
        own_tags: [],
        presence: undefined,
        chat_session: null,
        chat_session_id: null,
        is_verified: false,
        has_custom_avatar: false,
    };

    store.setCurrentProfile(stub);
    store.setProfileLoading(false);
    maybeSaveGridScrollBeforeProfile();
    showScreen('profile');
}

/** Open a profile from the AI Match list using list-scoped visibility (GET /ai-match/profile). */
export async function openAiMatchProfile(userId: number, seed?: AiMatchItem): Promise<void> {
    const store = useStrangerStore.getState();
    const listSeed = seed ? aiMatchItemToExtendedProfile(seed) : null;
    const resolvedSeed = resolveProfileForView(userId, listSeed);

    if (resolvedSeed) {
        store.setCurrentProfile(resolvedSeed);
        store.setProfileLoading(false);
    } else {
        store.setCurrentProfile(null);
        store.setProfileLoading(true);
    }

    maybeSaveGridScrollBeforeProfile();
    showScreen('profile');
    recordViewOfOpenedProfile(userId);

    // Skip re-fetch when view-cache is fresh and already has about-data.
    const viewCached = getProfileViewCache(userId);
    if (isProfileViewCacheFresh(userId) && viewCached && profileHasAboutData(viewCached)) {
        return;
    }

    try {
        const profile = await fetchAiMatchProfileById(userId);
        store.setCurrentProfile(profile);
        putProfileViewCache(userId, profile);
    } catch (err) {
        if (!resolvedSeed) {
            showScreen('users');
            throw err;
        }
    } finally {
        store.setProfileLoading(false);
    }
}

export async function blockUser(userId: number): Promise<void> {
    if (!userId) {
        throw new Error('شناسه کاربر برای مسدود کردن ضروری است.');
    }

    const store = useStrangerStore.getState();
    await apiPost('/safety/blocks', { blocked_user_id: userId });
    store.showToast('کاربر مسدود شد.', 'success');
    syncChatBlockStatus(userId, { is_blocked_by_me: true, is_blocked_by_them: false });
    const currentProfile = store.currentProfile;
    if (currentProfile?.user_id === userId) {
        const updated = {
            ...currentProfile,
            block_status: {
                ...currentProfile.block_status,
                is_blocked_by_me: true,
            },
        };
        store.setCurrentProfile(updated);
        putProfileViewCache(userId, updated);
    }
    await loadUsersPage(false, { skipCache: true });
}

/** Prevents duplicate Core inserts from double-tap / overlapping submits. */
let reportInFlight = false;

export function openReportModal(target: { userId: number; displayName: string }): void {
    useStrangerStore.getState().openReportModal(target);
}

export function closeReportModal(): void {
    useStrangerStore.getState().closeReportModal();
}

/**
 * Submit discovery report to Core (`POST /discovery/report`).
 * Pass `reasonId` when submitting immediately from a reason tap (before store settles).
 */
export async function submitReport(reasonIdOverride?: ReportReasonId): Promise<void> {
    const store = useStrangerStore.getState();
    const target = store.reportTarget;
    const reasonId = (reasonIdOverride ?? store.reportReasonId) as ReportReasonId | null;
    const note = store.reportNote;

    if (!target?.userId || !canSubmitReport(reasonId, note) || store.reportSending || reportInFlight) {
        return;
    }

    const reason = buildReportReason(reasonId as ReportReasonId, note);
    reportInFlight = true;
    store.setReportSending(true);
    store.setReportReasonId(reasonId);
    try {
        await apiPost('/discovery/report', {
            reported_user_id: target.userId,
            reason,
        });
        store.closeReportModal();
        store.showToast('گزارش ارسال شد.', 'success');
    } catch (err) {
        // Core keeps one open report per target — the earlier one is already
        // queued for review, so this is a finished flow rather than a failure.
        if (errorCode(err) === 'discovery.already_reported') {
            store.closeReportModal();
            store.showToast(errorMessage(err), 'info');

            return;
        }

        store.setReportSending(false);
        throw new Error(errorMessage(err, 'ارسال گزارش ناموفق بود.'));
    } finally {
        reportInFlight = false;
    }
}

export async function reportUser(userId: number, reason: string): Promise<void> {
    if (!userId) {
        throw new Error('شناسه کاربر برای گزارش ضروری است.');
    }
    const trimmed = reason.trim();
    if (!trimmed) {
        throw new Error('دلیل گزارش ضروری است.');
    }
    if (reportInFlight) {
        return;
    }

    reportInFlight = true;
    try {
        await apiPost('/discovery/report', {
            reported_user_id: userId,
            reason: trimmed,
        });
        useStrangerStore.getState().showToast('گزارش ارسال شد.', 'success');
    } finally {
        reportInFlight = false;
    }
}

export async function unblockUser(userId: number): Promise<void> {
    if (!userId) {
        throw new Error('شناسه کاربر برای رفع مسدودیت ضروری است.');
    }

    const store = useStrangerStore.getState();
    await apiDelete(`/safety/blocks/${userId}`);
    store.showToast('مسدودیت برداشته شد.', 'success');
    syncChatBlockStatus(userId, { is_blocked_by_me: false, is_blocked_by_them: false });

    const { currentProfile, currentScreen } = useStrangerStore.getState();
    if (currentProfile?.user_id === userId) {
        await openProfile(userId);
    }
    if (currentScreen === 'blocked' || currentScreen === 'settings') {
        await loadBlockedPage(false);
    }
    await loadUsersPage(false, { skipCache: true });
}

export async function loadBlockedPage(append = false): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.blockedLoading) {
        return;
    }
    if (append && store.blockedCurrentPage >= store.blockedLastPage) {
        return;
    }

    store.setBlockedLoading(true);
    const targetPage = append ? store.blockedCurrentPage + 1 : 1;

    try {
        const raw = await apiGet<unknown>('/safety/blocks');
        const data = mapBlockedUsers(raw);
        const list = data.users || [];
        const meta = data.meta || {};

        store.setBlocked(list as UserListItem[], append);
        store.setBlockedPagination(meta.current_page || targetPage, meta.last_page || 1);
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا', 'error');
    } finally {
        store.setBlockedLoading(false);
    }
}

export async function openBlockedUsers(): Promise<void> {
    await loadBlockedPage(false);
    showScreen('blocked');
}
