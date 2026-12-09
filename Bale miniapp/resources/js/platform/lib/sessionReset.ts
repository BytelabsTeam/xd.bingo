import { useChatStore } from '@/features/chat/state/chatStore';
import { clearPrehydratedAiMatchList } from '@/features/stranger/api/aiMatchApi';
import { resetDiscoveryScrollState } from '@/features/stranger/helpers/gridDiscoveryScroll';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { clearProfileViewCache } from '@/platform/lib/profileViewCache';

/**
 * Drop in-memory stranger/chat state so a Telegram account switch cannot flash
 * the previous user's profile, discovery list, or inbox for one frame.
 * Persistent caches are keyed by Telegram user id and are left alone.
 */
export function resetClientSessionState(): void {
    clearProfileViewCache();
    clearPrehydratedAiMatchList();
    resetDiscoveryScrollState();

    useChatStore.setState({
        currentUserId: null,
        inbox: [],
        inboxLoaded: false,
        inboxFetching: false,
        sessions: {},
        messages: {},
        typingBySession: {},
        presenceByUserId: {},
        entrySyncing: {},
    });

    useStrangerStore.setState({
        cachedProfile: null,
        currentProfile: null,
        profileComplete: false,
        primaryFaceReady: false,
        users: [],
        usersCurrentPage: 0,
        usersLastPage: 1,
        usersLoading: false,
        usersRefreshing: false,
        discoveryExpiresAt: null,
        discoveryExhausted: false,
        discoveryFilters: null,
        discoveryDeckEpoch: 0,
        discoveryFilterSheetOpen: false,
        discoveryExhaustedMarking: false,
        subscription: null,
        scheduled: null,
        entitlements: {},
        remainingQuotas: {},
        homeNotice: '',
        hasActiveChat: false,
        inQueue: false,
        activeChatPartnerId: null,
        likesReceivedCount: 0,
        likesList: [],
        likesMeta: null,
        likeStatusByUserId: {},
        likeBusyByUserId: {},
        matchCelebration: null,
        alreadyChattingDialog: null,
        likeNotification: null,
        unlockLikeConfirm: null,
        profileViewsReceivedCount: 0,
        profileViewsList: [],
        profileViewsMeta: null,
        unlockProfileViewConfirm: null,
        likesInboxTab: 'likes',
    });
}
