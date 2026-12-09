import { useChatStore } from '@/features/chat/state/chatStore';
import { useMediaDownloadStore } from '@/features/chat/state/mediaDownloadStore';
import { useOnboardingStore } from '@/features/onboarding/state/onboardingStore';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export function captureStateSnapshot(): Record<string, unknown> {
    const stranger = useStrangerStore.getState();
    const chat = useChatStore.getState();
    const onboarding = useOnboardingStore.getState();
    const mediaDl = useMediaDownloadStore.getState();

    return {
        stranger: {
            currentScreen: stranger.currentScreen,
            activeBottomTab: stranger.activeBottomTab,
            activeHomeTab: stranger.activeHomeTab,
            usersLoading: stranger.usersLoading,
            usersRefreshing: stranger.usersRefreshing,
            likesListLoading: stranger.likesListLoading,
            chatSessionsLoading: stranger.chatSessionsLoading,
            profileLoading: stranger.profileLoading,
            profileComplete: stranger.profileComplete,
            primaryFaceReady: stranger.primaryFaceReady,
            coreUnavailable: stranger.coreUnavailable,
            coreRetrying: stranger.coreRetrying,
            telegramAuthBlocked: stranger.telegramAuthBlocked,
            telegramAuthError: stranger.telegramAuthError,
            subscription: stranger.subscription,
            remainingQuotas: stranger.remainingQuotas,
            likesReceivedCount: stranger.likesReceivedCount,
            likesEnabled: stranger.likesEnabled,
            usersCount: stranger.users.length,
            likesListCount: stranger.likesList.length,
            toastVisible: stranger.toastVisible,
            toastMessage: stranger.toastMessage,
        },
        chat: {
            currentUserId: chat.currentUserId,
            connection: chat.connection,
            hasEverConnected: chat.hasEverConnected,
            realtimeStartFailed: chat.realtimeStartFailed,
            inboxLoaded: chat.inboxLoaded,
            inboxFetching: chat.inboxFetching,
            inboxCount: chat.inbox.length,
            sessionCount: Object.keys(chat.sessions).length,
            messageSessionCount: Object.keys(chat.messages).length,
            entrySyncing: chat.entrySyncing,
        },
        onboarding: {
            view: onboarding.view,
            sending: onboarding.sending,
            photoBusy: onboarding.photoBusy,
            retryAction: onboarding.retryAction,
            onboardingCompleted: onboarding.status?.onboarding_completed ?? null,
            conversationPhase: onboarding.status?.conversation_phase ?? null,
            missingRequirements: onboarding.status?.missing_requirements ?? [],
        },
        mediaDownload: {
            entryCount: Object.keys(mediaDl.entries).length,
        },
        capturedAt: new Date().toISOString(),
    };
}
