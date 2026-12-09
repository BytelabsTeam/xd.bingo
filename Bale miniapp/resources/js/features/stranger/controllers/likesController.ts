import {
    fetchLikesMeta,
    fetchLikesReceived,
    isLikesFeatureDisabledError,
    sendLike,
    unlockLike,
    type LikeReceivedItem,
} from '@/features/stranger/api/likesApi';
import { refreshAiMatchListCache } from '@/features/stranger/api/aiMatchApi';
import { chatThreadPath } from '@/platform/api/endpoints';
import { handlePlanGate, isPlanGateError } from '@/platform/errors/planGate';
import { navigateTo } from '@/platform/navigation';
import { handleFeatureDisabled } from '@/platform/errors/featureDisabled';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../state/strangerStore';
import { openProfile } from './profileController';

const PENDING_LIKES_KEY = 'nahsenas_pending_likes';
const LIKE_INTRO_COUNT_KEY = 'nahsenas_like_intro_count';
const LIKE_INTRO_MAX_SHOWS = 2;

function getLikeIntroShowCount(): number {
    try {
        const raw = localStorage.getItem(LIKE_INTRO_COUNT_KEY);
        const count = raw == null ? 0 : Number(raw);
        return Number.isFinite(count) && count >= 0 ? count : 0;
    } catch {
        return 0;
    }
}

function shouldShowLikeIntro(): boolean {
    return getLikeIntroShowCount() < LIKE_INTRO_MAX_SHOWS;
}

function markLikeIntroShown(): void {
    try {
        localStorage.setItem(LIKE_INTRO_COUNT_KEY, String(getLikeIntroShowCount() + 1));
    } catch {
        // localStorage may be unavailable in some WebView modes
    }
}

/** True when chat-inbox asked to open Likes after stranger shell mounts/bootstraps. */
export function consumePendingLikesScreen(): boolean {
    try {
        if (sessionStorage.getItem(PENDING_LIKES_KEY) === '1') {
            sessionStorage.removeItem(PENDING_LIKES_KEY);
            return true;
        }
    } catch {
        // sessionStorage may be unavailable in some WebView modes
    }
    return false;
}

export function openLikesScreen(options?: { tab?: 'likes' | 'views' }): void {
    void import('./profileViewsController').then((m) => {
        m.openLikesInbox(options);
    });
}

function patchLikesLockedCount(delta: number): void {
    const store = useStrangerStore.getState();
    const meta = store.likesMeta;
    if (!meta) {
        return;
    }
    store.setLikesMeta({
        ...meta,
        received_locked_count: Math.max(0, meta.received_locked_count + delta),
    });
}

export async function probeLikesFeature(): Promise<void> {
    const store = useStrangerStore.getState();
    try {
        const meta = await fetchLikesMeta();
        store.setLikesEnabled(true);
        store.setLikesMeta(meta);
        store.setLikesReceivedCount(meta.received_visible_count);
    } catch (err) {
        if (isLikesFeatureDisabledError(err)) {
            store.setLikesEnabled(false);
            store.setLikesReceivedCount(0);
            return;
        }
        // Network errors: keep optimistic enabled so cold-start hub still works.
    }
}

export async function loadLikesReceived(options?: { force?: boolean }): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.likesListLoading) {
        return;
    }
    // Known-empty from bootstrap/WS count — skip HTTP + skeleton flash.
    // `force` lets callers revalidate even when the inbox is empty.
    if (!options?.force && store.likesReceivedCount === 0) {
        store.setLikesList([]);
        return;
    }
    store.setLikesListLoading(true);
    try {
        const data = await fetchLikesReceived();
        store.setLikesEnabled(true);
        store.setLikesList(data.items);
        for (const item of data.items) {
            const id = item.profile.user_id;
            if (id && typeof item.profile.liked === 'boolean') {
                store.setLikeStatus(id, item.profile.liked);
            }
        }
        store.setLikesMeta({
            send_coins: data.send_coins,
            unlock_coins: data.unlock_coins,
            received_visible_count: data.items.length,
            received_locked_count: data.items.filter((i) => !i.unlocked).length,
        });
        store.setLikesReceivedCount(data.items.length);
    } catch (err) {
        if (isLikesFeatureDisabledError(err)) {
            store.setLikesEnabled(false);
            store.setLikesList([]);
            store.setLikesReceivedCount(0);
            handleFeatureDisabled(err);
            return;
        }
        store.showToast(err instanceof Error ? err.message : 'خطا در بارگذاری لایک‌ها', 'error');
    } finally {
        store.setLikesListLoading(false);
    }
}

export function shouldAskLikeProfileConfirm(): boolean {
    const store = useStrangerStore.getState();
    store.syncProfileCompleteFromCache();
    return !store.profileComplete;
}

export async function beginLikeFlow(userId: number): Promise<void> {
    const store = useStrangerStore.getState();
    if (!store.likesEnabled) {
        return;
    }
    if (!requirePrimaryFaceReady()) {
        return;
    }
    if (shouldAskLikeProfileConfirm()) {
        store.setPendingSendUserId(userId);
        store.setIncompleteProfileOpen(true);
        return;
    }
    await maybeSendLikeWithIntro(userId);
}

async function maybeSendLikeWithIntro(userId: number): Promise<void> {
    if (shouldShowLikeIntro()) {
        useStrangerStore.getState().setLikeIntroPendingUserId(userId);
        return;
    }
    await sendLikeToUser(userId);
}

export function closeLikeIntro(): void {
    useStrangerStore.getState().setLikeIntroPendingUserId(null);
}

export async function confirmLikeIntroAndSend(): Promise<void> {
    const store = useStrangerStore.getState();
    const userId = store.likeIntroPendingUserId;
    store.setLikeIntroPendingUserId(null);
    if (userId == null) {
        return;
    }
    markLikeIntroShown();
    await sendLikeToUser(userId);
}

export async function sendPendingLikeAnyway(): Promise<void> {
    const store = useStrangerStore.getState();
    const userId = store.pendingSendUserId;
    store.setIncompleteProfileOpen(false);
    store.setPendingSendUserId(null);
    if (userId == null) {
        return;
    }
    await maybeSendLikeWithIntro(userId);
}

export async function sendLikeToUser(userId: number): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.likeBusyByUserId[userId]) {
        return;
    }
    store.setLikeBusy(userId, true);
    try {
        const result = await sendLike(userId);
        store.setLikeStatus(userId, true);

        if (result.matched && result.already_chatting && result.chat_session_id) {
            store.showToast('مچ شدید — همین الان باهاش چت دارید!', 'success');
            store.setAlreadyChattingDialog({
                userId: result.liked_user_id,
                chatSessionId: result.chat_session_id,
                displayName: store.currentProfile?.user_id === userId
                    ? store.currentProfile.display_name
                    : undefined,
            });
            return;
        }

        if (result.matched) {
            store.showToast('مچ شدید!', 'success');
            store.setMatchCelebration({
                partnerUserId: result.liked_user_id,
                chatSessionId: result.chat_session_id ?? null,
            });
            return;
        }

        store.showToast('لایک ارسال شد.', 'success');
    } catch (err) {
        if (isAlreadyLikedError(err)) {
            store.setLikeStatus(userId, true);
            return;
        }
        if (isLikesFeatureDisabledError(err)) {
            store.setLikesEnabled(false);
            handleFeatureDisabled(err);
            return;
        }
        if (isPlanGateError(err)) {
            handlePlanGate(err);
            return;
        }
        store.showToast(err instanceof Error ? err.message : 'خطا در ارسال لایک', 'error');
    } finally {
        store.setLikeBusy(userId, false);
        void refreshAiMatchListCache();
    }
}

/** Prefer embedded `liked` from discovery/profile payloads (contract 5.14.0+). */
export function ensureLikeStatus(userId: number): boolean {
    const store = useStrangerStore.getState();
    if (!store.likesEnabled || userId <= 0) {
        return false;
    }
    return Boolean(store.likeStatusByUserId[userId]);
}

function isAlreadyLikedError(err: unknown): boolean {
    if (!(err instanceof Error)) {
        return false;
    }
    if (/already liked/i.test(err.message)) {
        return true;
    }
    if (err.name !== 'ApiError') {
        return false;
    }
    const data = (err as { data?: unknown }).data;
    if (data && typeof data === 'object') {
        const code = (data as { code?: unknown }).code;
        if (code === 'like.already_liked') {
            return true;
        }
    }
    return false;
}

export function promptUnlockLike(item: LikeReceivedItem): void {
    const store = useStrangerStore.getState();
    const unlockCoins = store.likesMeta?.unlock_coins ?? 0;
    store.setUnlockLikeConfirm({
        likeId: item.like_id,
        unlockCoins,
        displayName: item.profile.display_name || 'کاربر',
    });
}

export function closeUnlockLikeConfirm(): void {
    useStrangerStore.getState().setUnlockLikeConfirm(null);
}

export async function confirmUnlockLike(): Promise<void> {
    const store = useStrangerStore.getState();
    const confirm = store.unlockLikeConfirm;
    if (!confirm) {
        return;
    }
    store.setUnlockLikeConfirm(null);
    await unlockLikeItem(confirm.likeId);
}

export async function unlockLikeItem(likeId: number): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.likeUnlockBusyId === likeId) {
        return;
    }
    store.setLikeUnlockBusyId(likeId);
    try {
        const result = await unlockLike(likeId);
        const wasLocked = store.likesList.some((row) => row.like_id === likeId && !row.unlocked);

        if (result.item.has_direct_chat && result.item.chat_session_id) {
            store.setLikesList(store.likesList.filter((row) => row.like_id !== likeId));
            const nextVisible = Math.max(0, store.likesReceivedCount - 1);
            store.setLikesReceivedCount(nextVisible);
            const meta = store.likesMeta;
            if (meta) {
                store.setLikesMeta({
                    ...meta,
                    received_visible_count: nextVisible,
                    received_locked_count: wasLocked
                        ? Math.max(0, meta.received_locked_count - 1)
                        : meta.received_locked_count,
                });
            }
        } else {
            store.setLikesList(
                store.likesList.map((row) => (row.like_id === likeId ? result.item : row)),
            );
            if (wasLocked) {
                patchLikesLockedCount(-1);
            }
        }
        store.showToast('پروفایل باز شد.', 'success');

        if (result.item.has_direct_chat && result.item.chat_session_id) {
            store.setAlreadyChattingDialog({
                userId: result.item.profile.user_id ?? 0,
                chatSessionId: result.item.chat_session_id,
                displayName: result.item.profile.display_name,
                avatarUrl: result.item.profile.avatar_url,
            });
            return;
        }
    } catch (err) {
        if (isLikesFeatureDisabledError(err)) {
            store.setLikesEnabled(false);
            handleFeatureDisabled(err);
            return;
        }
        if (isPlanGateError(err)) {
            handlePlanGate(err);
            return;
        }
        store.showToast(err instanceof Error ? err.message : 'خطا در باز کردن لایک', 'error');
    } finally {
        store.setLikeUnlockBusyId(null);
    }
}

export function handleLikeCardTap(item: LikeReceivedItem): void {
    if (!item.unlocked) {
        promptUnlockLike(item);
        return;
    }
    if (item.has_direct_chat && item.chat_session_id) {
        useStrangerStore.getState().setAlreadyChattingDialog({
            userId: item.profile.user_id ?? 0,
            chatSessionId: item.chat_session_id,
            displayName: item.profile.display_name,
            avatarUrl: item.profile.avatar_url,
        });
        return;
    }
    const userId = item.profile.user_id;
    if (userId) {
        // Like cards already carry PublicProfile own_tags — pass as seed so we
        // do not wait on GET /profile/{id} just to paint ویژگی‌های شخصی.
        // Return tab is captured by showScreen overlay stack (activeBottomTab=likes).
        void openProfile(userId, { seed: item.profile });
    }
}

export function closeAlreadyChattingDialog(refreshList = true): void {
    useStrangerStore.getState().setAlreadyChattingDialog(null);
    if (refreshList) {
        void loadLikesReceived();
        void import('./profileViewsController').then((m) => {
            if (useStrangerStore.getState().likesInboxTab === 'views') {
                void m.loadProfileViewsReceived();
            }
        });
    }
}

export function openAlreadyChattingSession(): void {
    const dialog = useStrangerStore.getState().alreadyChattingDialog;
    if (!dialog?.chatSessionId) {
        return;
    }
    closeAlreadyChattingDialog(true);
    navigateTo(chatThreadPath(dialog.chatSessionId));
}

export function closeMatchCelebration(): void {
    useStrangerStore.getState().setMatchCelebration(null);
}

export function openMatchCelebrationChat(): void {
    const celebration = useStrangerStore.getState().matchCelebration;
    if (!celebration?.chatSessionId) {
        return;
    }
    const sessionId = celebration.chatSessionId;
    closeMatchCelebration();
    navigateTo(chatThreadPath(sessionId));
}

/** Resolve match banner CTA from inbox WS / like response. */
export function resolveMatchCelebrationSession(
    sessionId: number,
    partnerUserId?: number | null,
    matchedViaLike?: boolean,
): void {
    const store = useStrangerStore.getState();
    const celebration = store.matchCelebration;
    if (!celebration) {
        return;
    }
    if (celebration.chatSessionId) {
        return;
    }
    if (partnerUserId != null && celebration.partnerUserId === partnerUserId) {
        store.setMatchCelebration({ ...celebration, chatSessionId: sessionId });
        return;
    }
    if (matchedViaLike && partnerUserId == null) {
        store.setMatchCelebration({ ...celebration, chatSessionId: sessionId });
    }
}

export function bumpLikesReceivedCount(delta = 1): void {
    const store = useStrangerStore.getState();
    if (!store.likesEnabled) {
        return;
    }
    const nextVisible = Math.max(0, store.likesReceivedCount + delta);
    store.setLikesReceivedCount(nextVisible);
    const meta = store.likesMeta;
    if (meta) {
        store.setLikesMeta({
            ...meta,
            received_visible_count: nextVisible,
            received_locked_count: delta > 0
                ? Math.max(0, meta.received_locked_count + delta)
                : meta.received_locked_count,
        });
    } else if (delta > 0) {
        store.setLikesMeta({
            send_coins: 0,
            unlock_coins: 0,
            received_visible_count: nextVisible,
            received_locked_count: delta,
        });
    }
}
