import { create } from 'zustand';
import type { AiOnboardingMessage, AiOnboardingStatus, TelegramPhotoPreview } from '@/platform/api/types';

export type OnboardingView = 'splash' | 'loading' | 'base_data' | 'chat' | 'completed' | 'blocked';

export type TelegramPhotoStatus = 'unchecked' | 'checking' | 'available' | 'unavailable';

export type OnboardingRetryAction =
    | { kind: 'send_text'; message: string }
    | { kind: 'send_own_tag_ids'; ownTagIds: number[]; echo?: string }
    | { kind: 'send_looking_for'; lookingFor: string; echo?: string }
    | { kind: 'submit_base_data'; displayName: string; gender: string; birthDate: string }
    | { kind: 'match_feedback'; candidateId: number; liked: boolean; reason?: string }
    | { kind: 'import_telegram_photo' }
    | { kind: 'import_telegram_photos'; indices: number[]; files?: File[] }
    | { kind: 'skip_photo' };

export interface OnboardingStore {
    view: OnboardingView;
    status: AiOnboardingStatus | null;
    sending: boolean;
    photoBusy: boolean;
    pendingPhotoPreviewUrl: string | null;
    howItWorksOpen: boolean;
    error: string;
    /** When set, the chat shows a retry button instead of a raw error banner. */
    retryAction: OnboardingRetryAction | null;
    /** TEMP: full error dump shown under the retry button for production debugging. */
    retryErrorDebug: string | null;
    /** Optimistic user message shown in chat while a send API call is in-flight. */
    optimisticUserMessage: string | null;
    /**
     * Client-side validation reply shown as an assistant bubble (e.g. invalid
     * display_name during base_data_display_name) without calling Core.
     */
    clientAssistantNotice: string | null;
    /**
     * Persistent user replies from the match-preview step. Core does not echo
     * like/dislike/reason feedback back into the `messages` transcript, so we keep
     * the member's own bubbles here and render them in the chat until the step ends.
     */
    matchFeedbackMessages: string[];
    /** Tracks whether the member has fetchable Telegram profile photos for the photo step. */
    telegramPhotoStatus: TelegramPhotoStatus;
    /**
     * The member's Telegram profile-photo previews (most-recent first; Platform
     * fetches up to Core's admin max), populated when telegramPhotoStatus becomes
     * 'available'. The unified onboarding photo sheet shows these with the same
     * delete control as gallery uploads; remaining tiles are imported on confirm.
     */
    telegramPhotoPreviews: TelegramPhotoPreview[];
    /**
     * Count of photos rejected for no face on the last onboarding import (contract
     * 5.28.0 `rejected[]`). Drives the picker face-missing hint.
     */
    lastPhotoFaceRejectCount: number;
    /**
     * Number of Core transcript messages to skip when entering chat view after the
     * base-data wizard. The backend auto-fills base_data phases via sendMessage(),
     * generating messages that duplicate the wizard UI. We skip those and show
     * only from the first real post-wizard message (e.g. location question).
     */
    coreStartMessageCount: number;
    /** Full pending_replies tail from the last status update (for transcript slicing). */
    pendingReplyTail: string[];
    /** Remaining assistant texts to reveal via sequential typing animation. */
    pendingReplyQueue: string[];
    /** Assistant bubbles already revealed by the pending-reply typing queue. */
    queuedAssistantMessages: AiOnboardingMessage[];
    /** Hide location yes/no quick replies immediately after the user taps one. */
    locationConfirmDismissed: boolean;

    setView: (view: OnboardingView) => void;
    setStatus: (status: AiOnboardingStatus | null) => void;
    setSending: (sending: boolean) => void;
    setPhotoBusy: (busy: boolean) => void;
    setPendingPhotoPreviewUrl: (url: string | null) => void;
    toggleHowItWorks: () => void;
    setError: (message: string) => void;
    setRetryAction: (action: OnboardingRetryAction | null) => void;
    setRetryErrorDebug: (debug: string | null) => void;
    setOptimisticUserMessage: (msg: string | null) => void;
    setClientAssistantNotice: (message: string | null) => void;
    addMatchFeedbackMessage: (msg: string) => void;
    clearMatchFeedbackMessages: () => void;
    setTelegramPhotoStatus: (s: TelegramPhotoStatus) => void;
    setTelegramPhotoPreviews: (previews: TelegramPhotoPreview[]) => void;
    setLastPhotoFaceRejectCount: (count: number) => void;
    removeTelegramPhotoPreviewsByIndices: (indices: number[]) => void;
    setCoreStartMessageCount: (n: number) => void;
    setPendingReplyTail: (tail: string[]) => void;
    setPendingReplyQueue: (queue: string[]) => void;
    appendQueuedAssistantMessage: (message: AiOnboardingMessage) => void;
    clearPendingReplyState: () => void;
    setLocationConfirmDismissed: (dismissed: boolean) => void;
}

export const useOnboardingStore = create<OnboardingStore>((set) => ({
    view: 'splash',
    status: null,
    sending: false,
    photoBusy: false,
    pendingPhotoPreviewUrl: null,
    howItWorksOpen: false,
    error: '',
    retryAction: null,
    retryErrorDebug: null,
    optimisticUserMessage: null,
    clientAssistantNotice: null,
    matchFeedbackMessages: [],
    telegramPhotoStatus: 'unchecked',
    telegramPhotoPreviews: [],
    lastPhotoFaceRejectCount: 0,
    coreStartMessageCount: 0,
    pendingReplyTail: [],
    pendingReplyQueue: [],
    queuedAssistantMessages: [],
    locationConfirmDismissed: false,

    setView: (view) => set({ view }),
    setStatus: (status) => set({ status }),
    setSending: (sending) => set({ sending }),
    setPhotoBusy: (photoBusy) => set({ photoBusy }),
    setPendingPhotoPreviewUrl: (pendingPhotoPreviewUrl) => set({ pendingPhotoPreviewUrl }),
    toggleHowItWorks: () => set((s) => ({ howItWorksOpen: !s.howItWorksOpen })),
    setError: (error) => set({ error }),
    setRetryAction: (retryAction) => set({ retryAction }),
    setRetryErrorDebug: (retryErrorDebug) => set({ retryErrorDebug }),
    setOptimisticUserMessage: (optimisticUserMessage) => set({ optimisticUserMessage }),
    setClientAssistantNotice: (clientAssistantNotice) => set({ clientAssistantNotice }),
    addMatchFeedbackMessage: (msg) =>
        set((s) => ({ matchFeedbackMessages: [...s.matchFeedbackMessages, msg] })),
    clearMatchFeedbackMessages: () =>
        set((s) => (s.matchFeedbackMessages.length ? { matchFeedbackMessages: [] } : s)),
    setTelegramPhotoStatus: (telegramPhotoStatus) => set({ telegramPhotoStatus }),
    setTelegramPhotoPreviews: (telegramPhotoPreviews) => set({ telegramPhotoPreviews }),
    setLastPhotoFaceRejectCount: (lastPhotoFaceRejectCount) => set({ lastPhotoFaceRejectCount }),
    removeTelegramPhotoPreviewsByIndices: (indices) => {
        if (indices.length === 0) {
            return;
        }
        const remove = new Set(indices);
        set((s) => ({
            telegramPhotoPreviews: s.telegramPhotoPreviews.filter((preview) => !remove.has(preview.index)),
        }));
    },
    setCoreStartMessageCount: (coreStartMessageCount) => set({ coreStartMessageCount }),
    setPendingReplyTail: (pendingReplyTail) => set({ pendingReplyTail }),
    setPendingReplyQueue: (pendingReplyQueue) => set({ pendingReplyQueue }),
    appendQueuedAssistantMessage: (message) =>
        set((s) => ({ queuedAssistantMessages: [...s.queuedAssistantMessages, message] })),
    clearPendingReplyState: () =>
        set({ pendingReplyTail: [], pendingReplyQueue: [], queuedAssistantMessages: [] }),
    setLocationConfirmDismissed: (locationConfirmDismissed) => set({ locationConfirmDismissed }),
}));
