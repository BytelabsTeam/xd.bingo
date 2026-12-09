import { formatUserError } from '@/platform/errors/userError';
import { setAdminUser, setBetaUser } from '@/platform/debug/debugFlags';
import { create } from 'zustand';
import type {
    BootstrapData,
    ChatSessionItem,
    ChatSessionRef,
    DebugPayload,
    DiscoveryFilters,
    HomeTab,
    Payment,
    PlanEntitlementsMap,
    PlanGateInfo,
    PlanMeSnapshot,
    PlanRemainingQuotas,
    PlanSubscriptionSnapshot,
    Province,
    ReferralCode,
    ReferralHubPreview,
    ReferralInvite,
    ReferralRewardsSummary,
    ScreenName,
    SubscriptionPlan,
    UserListItem,
    UserProfile,
} from '@/platform/api/types';
import type { LikeReceivedItem, LikesMeta } from '@/features/stranger/api/likesApi';
import type {
    ProfileViewReceivedItem,
    ProfileViewsMeta,
} from '@/features/stranger/api/profileViewsApi';
import {
    bottomTabTitle,
    buildHomeNotice,
    getDefaultAvatarUrl,
    profileFieldsAreComplete,
    screenTitle,
    type BottomTab,
} from '../helpers';
import type { EditPhotoEntry } from '../helpers/photoEditHelpers';

export type { BottomTab };

export interface EditFormState {
    display_name: string;
    bio: string;
    birth_year: number;
    birth_month: number;
    birth_day: number;
    height: string;
    gender: string;
    /** Contract 7.1.0 — relationship intent enum id, or '' when unset. */
    looking_for: string;
    province: string;
    city: string;
    avatarPreview: string;
    /** Draft catalog own-tag ids for PUT /profile (only sent when ownTagsDirty). */
    own_tag_ids: number[];
    /** Labels for chips on the edit screen. */
    own_tags_preview: Array<{ id: number; name: string; category?: string }>;
    /** True when the wizard finished with ≥1 selection this edit session. */
    ownTagsDirty: boolean;
}

export interface EditTextBaseline {
    display_name: string;
    bio: string;
    birth_year: number;
    birth_month: number;
    birth_day: number;
    height: string;
    gender: string;
    looking_for: string;
    province: string;
    city: string;
}

export interface ExtendedProfile extends UserProfile {
    chat_session?: ChatSessionRef | null;
    block_status?: { is_blocked_by_me?: boolean; is_blocked_by_them?: boolean };
    mbti?: string;
}

export type DiscoveryViewMode = 'card' | 'grid';
export type AlertType = 'success' | 'error' | 'warning' | 'info';

export interface UnlockLikeConfirmState {
    likeId: number;
    unlockCoins: number;
    displayName?: string;
}

export interface UnlockProfileViewConfirmState {
    profileViewId: number;
    unlockCoins: number;
    displayName?: string;
}

export interface AlreadyChattingDialogState {
    userId: number;
    chatSessionId: number;
    displayName?: string;
    avatarUrl?: string;
}

export interface MatchCelebrationState {
    partnerUserId: number;
    chatSessionId: number | null;
}

export type LikesInboxTab = 'likes' | 'views';

export type AppNotificationKind = 'like' | 'message' | 'match' | 'profile_view';

export interface LikeNotificationState {
    id: number;
    kind: AppNotificationKind;
    title: string;
    body: string;
    /** Present for `kind: 'message' | 'match'` — toast deep-links to this session. */
    sessionId?: number;
}

export interface StrangerStore {
    currentScreen: ScreenName;
    activeHomeTab: HomeTab;
    activeBottomTab: BottomTab;
    headerTitle: string;
    showHeaderBack: boolean;
    discoveryViewMode: DiscoveryViewMode;

    cachedProfile: UserProfile | null;
    currentProfile: ExtendedProfile | null;
    profileLoading: boolean;
    profileComplete: boolean;
    /** Contract 7.3.0 — primary gallery photo with face. */
    primaryFaceReady: boolean;
    randomSearchIncompleteProfileAck: boolean;
    hasActiveChat: boolean;
    inQueue: boolean;
    activeChatPartnerId: number | null;
    homeNotice: string;

    subscription: PlanSubscriptionSnapshot | null;
    scheduled: PlanSubscriptionSnapshot | null;
    entitlements: PlanEntitlementsMap;
    remainingQuotas: PlanRemainingQuotas;

    users: UserListItem[];
    usersCurrentPage: number;
    usersLastPage: number;
    usersLoading: boolean;
    usersRefreshing: boolean;
    /** Core Discovery cooldown `expires_at` (null while feed is active — contract 8.0.0). */
    discoveryExpiresAt: string | null;
    /** Contract 8.0.0 — deck finished; empty until per-user cooldown ends. */
    discoveryExhausted: boolean;
    /** Contract 6.10.0 — persisted free Discovery filters. */
    discoveryFilters: DiscoveryFilters | null;
    /** Bumps when filters change so DiscoverScreen remounts the deck. */
    discoveryDeckEpoch: number;
    discoveryFilterSheetOpen: boolean;
    /** Guard against duplicate POST /discovery/exhausted. */
    discoveryExhaustedMarking: boolean;
    /** Timestamp until which the boost activate CSS effect should play. */
    boostEffectUntil: number | null;
    /** Per-user in-flight like send */
    likeBusyByUserId: Record<number, boolean>;
    likeStatusByUserId: Record<number, boolean>;

    /** Member Likes (2.30–2.31) */
    likesEnabled: boolean;
    likesReceivedCount: number;
    likesMeta: LikesMeta | null;
    likesList: LikeReceivedItem[];
    likesListLoading: boolean;
    likeUnlockBusyId: number | null;
    unlockLikeConfirm: UnlockLikeConfirmState | null;
    alreadyChattingDialog: AlreadyChattingDialogState | null;
    matchCelebration: MatchCelebrationState | null;
    likeNotification: LikeNotificationState | null;

    /** Profile Views (6.9.0) — inbox lives under Likes bottom tab */
    profileViewsEnabled: boolean;
    profileViewsReceivedCount: number;
    profileViewsMeta: ProfileViewsMeta | null;
    profileViewsList: ProfileViewReceivedItem[];
    profileViewsListLoading: boolean;
    profileViewUnlockBusyId: number | null;
    unlockProfileViewConfirm: UnlockProfileViewConfirmState | null;
    likesInboxTab: LikesInboxTab;

    /** Route to return to after closing a profile opened from the inbox / likes. */
    profileReturnRoute: string | null;

    /**
     * Bottom tab to restore when leaving plans overlay that was opened from a
     * main tab (discover, …) instead of the profile hub.
     */
    plansReturnTab: BottomTab | null;

    chatSessions: ChatSessionItem[];
    chatSessionsCurrentPage: number;
    chatSessionsLastPage: number;
    chatSessionsTotal: number;
    chatSessionsLoading: boolean;

    blocked: UserListItem[];
    blockedCurrentPage: number;
    blockedLastPage: number;
    blockedLoading: boolean;

    referralCode: ReferralCode | null;
    referralInvites: ReferralInvite[];
    referralSummary: ReferralRewardsSummary | null;
    referralHubPreview: ReferralHubPreview | null;
    referralLoading: boolean;
    referralHubPreviewLoading: boolean;
    referralApplying: boolean;

    subscriptionPlans: SubscriptionPlan[];
    subscriptionPlansLoading: boolean;
    paymentResult: Payment | null;
    /** The payment currently being polled on the result screen (for cancel). */
    activePaymentId: number | null;
    /** A "cancel payment" request is in flight. */
    paymentCanceling: boolean;

    editRemoveAvatar: boolean;
    editForm: EditFormState;
    editPhotos: EditPhotoEntry[];
    editPhotosBaseline: EditPhotoEntry[];
    editTextBaseline: EditTextBaseline | null;
    maxProfilePhotos: number;
    editFieldErrors: Record<string, boolean>;
    editSaving: boolean;
    editLoading: boolean;
    provinces: Province[];
    cities: Province[];
    citiesLoading: boolean;

    genderModalOpen: boolean;
    genderModalTitle: string;
    pendingRandomSearchAfterGender: boolean;
    randomSearchConfirmOpen: boolean;
    fullRestartConfirmOpen: boolean;
    randomSearchModeOpen: boolean;
    incompleteProfileOpen: boolean;
    primaryFaceRequiredOpen: boolean;
    profileCompletionNudgeOpen: boolean;
    profileCompleteCelebrationOpen: boolean;
    pendingSendUserId: number | null;
    likeIntroPendingUserId: number | null;
    randomSearchLoading: boolean;
    supportContactLoading: boolean;

    directMessageOpen: boolean;
    directMessageTarget: { userId: number; displayName: string; isVerified: boolean } | null;
    directMessageBody: string;
    directMessageSending: boolean;

    reportModalOpen: boolean;
    reportTarget: { userId: number; displayName: string } | null;
    reportReasonId: string | null;
    reportNote: string;
    reportSending: boolean;

    /** Plan access/quota gate shown on plan.access_denied / plan.quota_exceeded. */
    planGateOpen: boolean;
    planGateInfo: PlanGateInfo | null;
    /** Timestamp the gate last opened — used to swallow the redundant error toast. */
    planGateShownAt: number;
    /** Timestamp the feature-disabled warning last showed — used to swallow the
     *  redundant error toast the failing request's own catch block would show. */
    featureDisabledShownAt: number;

    toastMessage: string;
    toastVisible: boolean;
    toastType: AlertType;

    debugOpen: boolean;
    debugPayload: DebugPayload | null;
    debugMessage: string;

    telegramAuthBlocked: boolean;
    telegramAuthError: string;

    /** Nahsenas Core (or the backend) is unreachable — show the full-screen server-down gate. */
    coreUnavailable: boolean;
    /** A retry from the server-down screen is in flight. */
    coreRetrying: boolean;

    setScreen: (screen: ScreenName) => void;
    setActiveHomeTab: (tab: HomeTab) => void;
    setActiveBottomTab: (tab: BottomTab) => void;
    applyBootstrap: (data: BootstrapData) => void;
    setCachedProfile: (profile: UserProfile | null) => void;
    setCurrentProfile: (profile: ExtendedProfile | null) => void;
    setProfileLoading: (loading: boolean) => void;
    setProfileComplete: (value: boolean) => void;
    setPrimaryFaceReady: (value: boolean) => void;
    syncProfileCompleteFromCache: () => void;
    applyPlanMe: (me: PlanMeSnapshot) => void;
    setHomeNoticeFromBootstrap: (data: BootstrapData) => void;
    setInQueue: (inQueue: boolean) => void;

    setUsers: (users: UserListItem[], append: boolean) => void;
    setUsersPagination: (current: number, last: number) => void;
    setUsersLoading: (loading: boolean) => void;
    setUsersRefreshing: (refreshing: boolean) => void;
    setDiscoveryExpiresAt: (expiresAt: string | null) => void;
    setDiscoveryExhausted: (exhausted: boolean) => void;
    setDiscoveryFilters: (filters: DiscoveryFilters | null) => void;
    bumpDiscoveryDeckEpoch: () => void;
    setDiscoveryFilterSheetOpen: (open: boolean) => void;
    setDiscoveryExhaustedMarking: (marking: boolean) => void;
    /** After a successful first DM — discovery/profile show open-conversation CTA. */
    markUserAsChatPartner: (userId: number, sessionId: number) => void;
    setLikeBusy: (userId: number, busy: boolean) => void;
    setLikeStatus: (userId: number, liked: boolean) => void;

    setLikesEnabled: (enabled: boolean) => void;
    setLikesReceivedCount: (count: number) => void;
    setLikesMeta: (meta: LikesMeta | null) => void;
    setLikesList: (items: LikeReceivedItem[]) => void;
    setLikesListLoading: (loading: boolean) => void;
    setLikeUnlockBusyId: (likeId: number | null) => void;
    setUnlockLikeConfirm: (state: UnlockLikeConfirmState | null) => void;
    setAlreadyChattingDialog: (state: AlreadyChattingDialogState | null) => void;
    setMatchCelebration: (state: MatchCelebrationState | null) => void;
    setLikeNotification: (state: LikeNotificationState | null) => void;
    setProfileViewsEnabled: (enabled: boolean) => void;
    setProfileViewsReceivedCount: (count: number) => void;
    setProfileViewsMeta: (meta: ProfileViewsMeta | null) => void;
    setProfileViewsList: (items: ProfileViewReceivedItem[]) => void;
    setProfileViewsListLoading: (loading: boolean) => void;
    setProfileViewUnlockBusyId: (profileViewId: number | null) => void;
    setUnlockProfileViewConfirm: (state: UnlockProfileViewConfirmState | null) => void;
    setLikesInboxTab: (tab: LikesInboxTab) => void;
    setProfileReturnRoute: (route: string | null) => void;
    setPlansReturnTab: (tab: BottomTab | null) => void;

    setChatSessions: (sessions: ChatSessionItem[], append: boolean) => void;
    setChatSessionsPagination: (current: number, last: number, total: number) => void;
    setChatSessionsLoading: (loading: boolean) => void;
    updateChatSession: (session: ChatSessionItem) => void;
    reorderChatSessions: () => void;

    setBlocked: (users: UserListItem[], append: boolean) => void;
    setBlockedPagination: (current: number, last: number) => void;
    setBlockedLoading: (loading: boolean) => void;

    setReferralCode: (code: ReferralCode | null) => void;
    setReferralInvites: (invites: ReferralInvite[]) => void;
    setReferralSummary: (summary: ReferralRewardsSummary | null) => void;
    setReferralHubPreview: (preview: ReferralHubPreview | null) => void;
    setReferralLoading: (loading: boolean) => void;
    setReferralHubPreviewLoading: (loading: boolean) => void;
    setReferralApplying: (applying: boolean) => void;
    resetReferralScreen: () => void;

    setSubscriptionPlans: (plans: SubscriptionPlan[]) => void;
    setSubscriptionPlansLoading: (loading: boolean) => void;
    setPaymentResult: (payment: Payment | null) => void;
    setActivePaymentId: (paymentId: number | null) => void;
    setPaymentCanceling: (canceling: boolean) => void;

    setEditRemoveAvatar: (value: boolean) => void;
    setEditForm: (patch: Partial<EditFormState>) => void;
    setEditPhotos: (photos: EditPhotoEntry[]) => void;
    setEditPhotosBaseline: (photos: EditPhotoEntry[]) => void;
    setEditTextBaseline: (baseline: EditTextBaseline | null) => void;
    setMaxProfilePhotos: (value: number) => void;
    resetEditForm: () => void;
    setEditFieldErrors: (errors: Record<string, boolean>) => void;
    setEditSaving: (saving: boolean) => void;
    setEditLoading: (loading: boolean) => void;
    setProvinces: (provinces: Province[]) => void;
    setCities: (cities: Province[]) => void;
    setCitiesLoading: (loading: boolean) => void;

    openGenderModal: (title?: string) => void;
    closeGenderModal: () => void;
    setGenderModalTitle: (title: string) => void;
    setPendingRandomSearchAfterGender: (value: boolean) => void;
    setRandomSearchConfirmOpen: (open: boolean) => void;
    setFullRestartConfirmOpen: (open: boolean) => void;
    setRandomSearchModeOpen: (open: boolean) => void;
    setIncompleteProfileOpen: (open: boolean) => void;
    setPrimaryFaceRequiredOpen: (open: boolean) => void;
    setProfileCompletionNudgeOpen: (open: boolean) => void;
    setProfileCompleteCelebrationOpen: (open: boolean) => void;
    setPendingSendUserId: (userId: number | null) => void;
    setLikeIntroPendingUserId: (userId: number | null) => void;
    setRandomSearchLoading: (loading: boolean) => void;
    setSupportContactLoading: (loading: boolean) => void;
    setRandomSearchIncompleteProfileAck: (value: boolean) => void;

    openDirectMessageModal: (target: { userId: number; displayName: string; isVerified: boolean }) => void;
    closeDirectMessageModal: () => void;
    setDirectMessageBody: (body: string) => void;
    setDirectMessageSending: (sending: boolean) => void;

    openReportModal: (target: { userId: number; displayName: string }) => void;
    closeReportModal: () => void;
    setReportReasonId: (reasonId: string | null) => void;
    setReportNote: (note: string) => void;
    setReportSending: (sending: boolean) => void;

    openPlanGateModal: (info?: PlanGateInfo | null) => void;
    closePlanGateModal: () => void;

    showToast: (message: string, type?: AlertType) => void;
    hideToast: () => void;
    setTelegramAuthBlocked: (blocked: boolean, message?: string) => void;
    setCoreUnavailable: (value: boolean) => void;
    setCoreRetrying: (value: boolean) => void;
    showDebugPanel: (debug: DebugPayload, message: string) => void;
    hideDebugPanel: () => void;
    setDiscoveryViewMode: (mode: DiscoveryViewMode) => void;
    triggerBoostEffect: () => void;
    clearBoostEffect: () => void;
}

const defaultEditForm = (): EditFormState => ({
    display_name: '',
    bio: '',
    birth_year: 0,
    birth_month: 0,
    birth_day: 0,
    height: '',
    gender: '',
    looking_for: '',
    province: '',
    city: '',
    avatarPreview: getDefaultAvatarUrl(),
    own_tag_ids: [],
    own_tags_preview: [],
    ownTagsDirty: false,
});

let toastTimer: ReturnType<typeof setTimeout> | null = null;

function computeHeader(screen: ScreenName, tab: HomeTab, bottomTab: BottomTab) {
    return {
        showHeaderBack: !['users', 'loading'].includes(screen),
        headerTitle: screen === 'users' ? bottomTabTitle(bottomTab, tab) : screenTitle(screen),
    };
}

export const useStrangerStore = create<StrangerStore>((set, get) => ({
    currentScreen: 'loading',
    activeHomeTab: 'users',
    activeBottomTab: 'discover',
    headerTitle: 'کاربران',
    showHeaderBack: false,

    cachedProfile: null,
    currentProfile: null,
    profileLoading: false,
    profileComplete: false,
    primaryFaceReady: false,
    randomSearchIncompleteProfileAck: false,
    hasActiveChat: false,
    inQueue: false,
    activeChatPartnerId: null,
    homeNotice: '',

    subscription: null,
    scheduled: null,
    entitlements: {},
    remainingQuotas: {},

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
    boostEffectUntil: null,
    likeBusyByUserId: {},
    likeStatusByUserId: {},

    likesEnabled: true,
    likesReceivedCount: 0,
    likesMeta: null,
    likesList: [],
    likesListLoading: false,
    likeUnlockBusyId: null,
    unlockLikeConfirm: null,
    alreadyChattingDialog: null,
    matchCelebration: null,
    likeNotification: null,

    profileViewsEnabled: true,
    profileViewsReceivedCount: 0,
    profileViewsMeta: null,
    profileViewsList: [],
    profileViewsListLoading: false,
    profileViewUnlockBusyId: null,
    unlockProfileViewConfirm: null,
    likesInboxTab: 'likes',

    profileReturnRoute: null,
    plansReturnTab: null,

    chatSessions: [],
    chatSessionsCurrentPage: 0,
    chatSessionsLastPage: 1,
    chatSessionsTotal: 0,
    chatSessionsLoading: false,

    blocked: [],
    blockedCurrentPage: 0,
    blockedLastPage: 1,
    blockedLoading: false,

    referralCode: null,
    referralInvites: [],
    referralSummary: null,
    referralHubPreview: null,
    referralLoading: false,
    referralHubPreviewLoading: false,
    referralApplying: false,

    subscriptionPlans: [],
    subscriptionPlansLoading: false,
    paymentResult: null,
    activePaymentId: null,
    paymentCanceling: false,

    editRemoveAvatar: false,
    editForm: defaultEditForm(),
    editPhotos: [],
    editPhotosBaseline: [],
    editTextBaseline: null,
    maxProfilePhotos: 6,
    editFieldErrors: {},
    editSaving: false,
    editLoading: false,
    provinces: [],
    cities: [],
    citiesLoading: false,

    genderModalOpen: false,
    genderModalTitle: 'به ما بگو دختر هستی یا پسر؟',
    pendingRandomSearchAfterGender: false,
    randomSearchConfirmOpen: false,
    fullRestartConfirmOpen: false,
    randomSearchModeOpen: false,
    incompleteProfileOpen: false,
    primaryFaceRequiredOpen: false,
    profileCompletionNudgeOpen: false,
    profileCompleteCelebrationOpen: false,
    pendingSendUserId: null,
    likeIntroPendingUserId: null,
    randomSearchLoading: false,
    supportContactLoading: false,

    directMessageOpen: false,
    directMessageTarget: null,
    directMessageBody: '',
    directMessageSending: false,

    reportModalOpen: false,
    reportTarget: null,
    reportReasonId: null,
    reportNote: '',
    reportSending: false,

    planGateOpen: false,
    planGateInfo: null,
    planGateShownAt: 0,
    featureDisabledShownAt: 0,

    toastMessage: '',
    toastVisible: false,
    toastType: 'info' as AlertType,

    debugOpen: false,
    debugPayload: null,
    debugMessage: '',

    telegramAuthBlocked: false,
    telegramAuthError: '',
    coreUnavailable: false,
    coreRetrying: false,
    discoveryViewMode: ((): DiscoveryViewMode => {
        const saved = localStorage.getItem('discovery_view_mode');
        return saved === 'card' ? 'card' : 'grid';
    })(),

    setScreen: (screen) => {
        const { activeHomeTab, activeBottomTab } = get();
        set({ currentScreen: screen, ...computeHeader(screen, activeHomeTab, activeBottomTab) });
    },

    setActiveHomeTab: (tab) => {
        const { currentScreen, activeBottomTab } = get();
        set({ activeHomeTab: tab, ...computeHeader(currentScreen, tab, activeBottomTab) });
    },

    setActiveBottomTab: (tab) => {
        const { currentScreen, activeHomeTab } = get();
        set({ activeBottomTab: tab, ...computeHeader(currentScreen, activeHomeTab, tab) });
    },

    applyBootstrap: (data) => {
        const cachedProfile = data.profile ?? null;
        const profileComplete = Boolean(
            data.profile_complete
            ?? cachedProfile?.is_complete
            ?? false,
        );

        const likesReceivedCount = Math.max(0, Number(data.likes_received_count ?? 0));
        const profileViewsReceivedCount = Math.max(0, Number(data.profile_views_received_count ?? 0));

        set({
            cachedProfile,
            profileComplete,
            primaryFaceReady: Boolean(
                data.primary_face_ready
                ?? cachedProfile?.primary_face_ready
                ?? false,
            ),
            randomSearchIncompleteProfileAck: Boolean(data.random_search_incomplete_profile_ack),
            hasActiveChat: Boolean(data.has_active_chat),
            inQueue: Boolean(data.in_queue),
            activeChatPartnerId: data.active_chat_partner_id ?? null,
            homeNotice: buildHomeNotice(data),
            subscription: data.subscription ?? null,
            scheduled: data.scheduled ?? null,
            entitlements: data.entitlements ?? {},
            remainingQuotas: data.remaining_quotas ?? {},
            maxProfilePhotos: Number(data.max_profile_photos || get().maxProfilePhotos || 6),
            likesReceivedCount,
            likesMeta: {
                send_coins: get().likesMeta?.send_coins ?? 0,
                unlock_coins: get().likesMeta?.unlock_coins ?? 0,
                received_visible_count: likesReceivedCount,
                received_locked_count: get().likesMeta?.received_locked_count ?? likesReceivedCount,
            },
            profileViewsReceivedCount,
            profileViewsMeta: {
                unlock_coins: get().profileViewsMeta?.unlock_coins ?? 0,
                received_visible_count: profileViewsReceivedCount,
                received_locked_count:
                    get().profileViewsMeta?.received_locked_count ?? profileViewsReceivedCount,
            },
        });

        if (data.is_beta !== undefined) {
            setBetaUser(Boolean(data.is_beta));
        }
        if (data.is_admin !== undefined) {
            setAdminUser(Boolean(data.is_admin));
        }
    },

    setCachedProfile: (profile) => set({ cachedProfile: profile }),
    setCurrentProfile: (profile) => set({ currentProfile: profile }),
    setProfileLoading: (loading) => set({ profileLoading: loading }),
    setProfileComplete: (value) => set({ profileComplete: value }),
    setPrimaryFaceReady: (value) => set({ primaryFaceReady: value }),

    syncProfileCompleteFromCache: () => {
        const { cachedProfile } = get();
        if (typeof cachedProfile?.is_complete === 'boolean') {
            set({ profileComplete: cachedProfile.is_complete });
            return;
        }
        set({ profileComplete: profileFieldsAreComplete(cachedProfile) });
    },

    applyPlanMe: (me) => set({
        subscription: me.subscription,
        scheduled: me.scheduled,
        entitlements: me.entitlements,
        remainingQuotas: me.remaining_quotas,
    }),

    setHomeNoticeFromBootstrap: (data) => set({ homeNotice: buildHomeNotice(data) }),

    setInQueue: (inQueue) => set({
        inQueue,
        homeNotice: buildHomeNotice({
            has_active_chat: get().hasActiveChat,
            in_queue: inQueue,
        }),
    }),

    setUsers: (users, append) => set((state) => ({
        users: append ? [...state.users, ...users] : users,
    })),

    setUsersPagination: (current, last) => set({ usersCurrentPage: current, usersLastPage: last }),
    setUsersLoading: (loading) => set({ usersLoading: loading }),
    setUsersRefreshing: (refreshing) => set({ usersRefreshing: refreshing }),
    setDiscoveryExpiresAt: (expiresAt) => set({ discoveryExpiresAt: expiresAt }),
    setDiscoveryExhausted: (exhausted) => set({ discoveryExhausted: exhausted }),
    setDiscoveryFilters: (filters) => set({ discoveryFilters: filters }),
    bumpDiscoveryDeckEpoch: () => set((s) => ({ discoveryDeckEpoch: s.discoveryDeckEpoch + 1 })),
    setDiscoveryFilterSheetOpen: (open) => set({ discoveryFilterSheetOpen: open }),
    setDiscoveryExhaustedMarking: (marking) => set({ discoveryExhaustedMarking: marking }),

    markUserAsChatPartner: (userId, sessionId) => set((state) => {
        if (!userId || !sessionId) {
            return state;
        }

        const users = state.users.map((user) => (
            user.user_id === userId
                ? {
                    ...user,
                    chat_session_id: sessionId,
                    is_active_chat_partner: true,
                }
                : user
        ));

        const currentProfile = state.currentProfile?.user_id === userId
            ? {
                ...state.currentProfile,
                chat_session_id: sessionId,
                chat_session: { session_id: sessionId },
            }
            : state.currentProfile;

        return { users, currentProfile };
    }),

    setLikeBusy: (userId, busy) => set((state) => {
        const next = { ...state.likeBusyByUserId };
        if (busy) {
            next[userId] = true;
        } else {
            delete next[userId];
        }
        return { likeBusyByUserId: next };
    }),

    setLikeStatus: (userId, liked) => set((state) => ({
        likeStatusByUserId: { ...state.likeStatusByUserId, [userId]: liked },
    })),

    setLikesEnabled: (enabled) => set({ likesEnabled: enabled }),
    setLikesReceivedCount: (count) => set({ likesReceivedCount: Math.max(0, count) }),
    setLikesMeta: (meta) => set({ likesMeta: meta }),
    setLikesList: (items) => set({ likesList: items }),
    setLikesListLoading: (loading) => set({ likesListLoading: loading }),
    setLikeUnlockBusyId: (likeId) => set({ likeUnlockBusyId: likeId }),
    setUnlockLikeConfirm: (state) => set({ unlockLikeConfirm: state }),
    setAlreadyChattingDialog: (state) => set({ alreadyChattingDialog: state }),
    setMatchCelebration: (state) => set({ matchCelebration: state }),
    setLikeNotification: (state) => set({ likeNotification: state }),
    setProfileViewsEnabled: (enabled) => set({ profileViewsEnabled: enabled }),
    setProfileViewsReceivedCount: (count) => set({ profileViewsReceivedCount: Math.max(0, count) }),
    setProfileViewsMeta: (meta) => set({ profileViewsMeta: meta }),
    setProfileViewsList: (items) => set({ profileViewsList: items }),
    setProfileViewsListLoading: (loading) => set({ profileViewsListLoading: loading }),
    setProfileViewUnlockBusyId: (profileViewId) => set({ profileViewUnlockBusyId: profileViewId }),
    setUnlockProfileViewConfirm: (state) => set({ unlockProfileViewConfirm: state }),
    setLikesInboxTab: (tab) => set({ likesInboxTab: tab }),
    setProfileReturnRoute: (route) => set({ profileReturnRoute: route }),
    setPlansReturnTab: (tab) => set({ plansReturnTab: tab }),

    setChatSessions: (sessions, append) => set((state) => ({
        chatSessions: append ? [...state.chatSessions, ...sessions] : sessions,
    })),

    setChatSessionsPagination: (current, last, total) => set({
        chatSessionsCurrentPage: current,
        chatSessionsLastPage: last,
        chatSessionsTotal: total,
    }),

    setChatSessionsLoading: (loading) => set({ chatSessionsLoading: loading }),

    updateChatSession: (session) => set((state) => ({
        chatSessions: state.chatSessions.map((item) => (
            item.session_id === session.session_id ? { ...item, ...session } : item
        )),
    })),

    reorderChatSessions: () => set((state) => ({
        chatSessions: [...state.chatSessions].sort((a, b) => {
            if (Boolean(a.is_pinned) !== Boolean(b.is_pinned)) {
                return a.is_pinned ? -1 : 1;
            }
            const aTime = a.last_message_at ? new Date(a.last_message_at).getTime() : 0;
            const bTime = b.last_message_at ? new Date(b.last_message_at).getTime() : 0;
            return bTime - aTime;
        }),
    })),

    setBlocked: (users, append) => set((state) => ({
        blocked: append ? [...state.blocked, ...users] : users,
    })),

    setBlockedPagination: (current, last) => set({ blockedCurrentPage: current, blockedLastPage: last }),
    setBlockedLoading: (loading) => set({ blockedLoading: loading }),

    setReferralCode: (code) => set({ referralCode: code }),
    setReferralInvites: (invites) => set({ referralInvites: invites }),
    setReferralSummary: (summary) => set({ referralSummary: summary }),
    setReferralHubPreview: (preview) => set({ referralHubPreview: preview }),
    setReferralLoading: (loading) => set({ referralLoading: loading }),
    setReferralHubPreviewLoading: (loading) => set({ referralHubPreviewLoading: loading }),
    setReferralApplying: (applying) => set({ referralApplying: applying }),
    resetReferralScreen: () => set({
        referralCode: null,
        referralInvites: [],
        referralSummary: null,
        referralLoading: false,
        referralApplying: false,
    }),

    setSubscriptionPlans: (plans) => set({ subscriptionPlans: plans }),
    setSubscriptionPlansLoading: (loading) => set({ subscriptionPlansLoading: loading }),
    setPaymentResult: (payment) => set({ paymentResult: payment }),
    setActivePaymentId: (paymentId) => set({ activePaymentId: paymentId }),
    setPaymentCanceling: (canceling) => set({ paymentCanceling: canceling }),

    setEditRemoveAvatar: (value) => set({ editRemoveAvatar: value }),

    setEditForm: (patch) => set((state) => ({
        editForm: { ...state.editForm, ...patch },
    })),

    setEditPhotos: (photos) => set({ editPhotos: photos }),
    setEditPhotosBaseline: (photos) => set({ editPhotosBaseline: photos }),
    setEditTextBaseline: (baseline) => set({ editTextBaseline: baseline }),
    setMaxProfilePhotos: (value) => set({ maxProfilePhotos: value }),

    resetEditForm: () => set({ editForm: defaultEditForm() }),

    setEditFieldErrors: (errors) => set({ editFieldErrors: errors }),
    setEditSaving: (saving) => set({ editSaving: saving }),
    setEditLoading: (loading) => set({ editLoading: loading }),
    setProvinces: (provinces) => set({ provinces }),
    setCities: (cities) => set({ cities }),
    setCitiesLoading: (loading) => set({ citiesLoading: loading }),

    openGenderModal: (title) => set({
        genderModalOpen: true,
        genderModalTitle: title || 'به ما بگو دختر هستی یا پسر؟',
    }),

    closeGenderModal: () => set({
        genderModalOpen: false,
        genderModalTitle: 'به ما بگو دختر هستی یا پسر؟',
    }),

    setGenderModalTitle: (title) => set({ genderModalTitle: title }),
    setPendingRandomSearchAfterGender: (value) => set({ pendingRandomSearchAfterGender: value }),
    setRandomSearchConfirmOpen: (open) => set({ randomSearchConfirmOpen: open }),
    setFullRestartConfirmOpen: (open) => set({ fullRestartConfirmOpen: open }),
    setRandomSearchModeOpen: (open) => set({ randomSearchModeOpen: open }),
    setIncompleteProfileOpen: (open) => set({ incompleteProfileOpen: open }),
    setPrimaryFaceRequiredOpen: (open) => set({ primaryFaceRequiredOpen: open }),
    setProfileCompletionNudgeOpen: (open) => set({ profileCompletionNudgeOpen: open }),
    setProfileCompleteCelebrationOpen: (open) => set({ profileCompleteCelebrationOpen: open }),
    setPendingSendUserId: (userId) => set({ pendingSendUserId: userId }),
    setLikeIntroPendingUserId: (userId) => set({ likeIntroPendingUserId: userId }),
    setRandomSearchLoading: (loading) => set({ randomSearchLoading: loading }),
    setSupportContactLoading: (loading) => set({ supportContactLoading: loading }),
    setRandomSearchIncompleteProfileAck: (value) => set({ randomSearchIncompleteProfileAck: value }),

    openDirectMessageModal: (target) => set({
        directMessageOpen: true,
        directMessageTarget: target,
        directMessageBody: '',
        directMessageSending: false,
    }),
    closeDirectMessageModal: () => set({
        directMessageOpen: false,
        directMessageTarget: null,
        directMessageBody: '',
        directMessageSending: false,
    }),
    setDirectMessageBody: (body) => set({ directMessageBody: body }),
    setDirectMessageSending: (sending) => set({ directMessageSending: sending }),

    openReportModal: (target) => set({
        reportModalOpen: true,
        reportTarget: target,
        reportReasonId: null,
        reportNote: '',
        reportSending: false,
    }),
    closeReportModal: () => set({
        reportModalOpen: false,
        reportTarget: null,
        reportReasonId: null,
        reportNote: '',
        reportSending: false,
    }),
    setReportReasonId: (reasonId) => set({ reportReasonId: reasonId }),
    setReportNote: (note) => set({ reportNote: note }),
    setReportSending: (sending) => set({ reportSending: sending }),

    openPlanGateModal: (info) => set({
        planGateOpen: true,
        planGateInfo: info ?? null,
        planGateShownAt: Date.now(),
    }),
    closePlanGateModal: () => set({ planGateOpen: false, planGateInfo: null }),

    showToast: (message, type = 'info') => {
        // A plan-gate error already surfaces the dedicated modal; swallow the
        // redundant error toast the failing request's catch would otherwise show.
        if (type === 'error' && Date.now() - get().planGateShownAt < 1200) {
            return;
        }
        // A gated action that 503s already surfaces the feature-disabled warning;
        // swallow the redundant error toast the caller's catch block would show.
        if (type === 'error' && Date.now() - get().featureDisabledShownAt < 1200) {
            return;
        }
        if (toastTimer) {
            clearTimeout(toastTimer);
        }
        const displayMessage = type === 'error' ? formatUserError(message) : message;
        set({ toastMessage: displayMessage, toastVisible: true, toastType: type });
        const duration = type === 'error' ? 4500 : 3200;
        toastTimer = setTimeout(() => {
            set({ toastVisible: false });
            toastTimer = null;
        }, duration);
    },

    hideToast: () => {
        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }
        set({ toastVisible: false });
    },

    setTelegramAuthBlocked: (blocked, message = '') => set({
        telegramAuthBlocked: blocked,
        telegramAuthError: message,
    }),

    setCoreUnavailable: (value) => set({ coreUnavailable: value }),
    setCoreRetrying: (value) => set({ coreRetrying: value }),

    showDebugPanel: (debug, message) => {
        if (!window.__MINIAPP_CONFIG__?.appDebug) {
            return;
        }
        set({ debugOpen: true, debugPayload: debug, debugMessage: message });
    },

    hideDebugPanel: () => set({ debugOpen: false, debugPayload: null, debugMessage: '' }),

    triggerBoostEffect: () => set({ boostEffectUntil: Date.now() + 1600 }),
    clearBoostEffect: () => set({ boostEffectUntil: null }),

    setDiscoveryViewMode: (mode) => {
        localStorage.setItem('discovery_view_mode', mode);
        set({ discoveryViewMode: mode });
    },
}));
