import type { MemberEventType } from '@/types/api';

export function notificationRoute(
    eventType: MemberEventType,
    payload: Record<string, unknown>,
): string | null {
    switch (eventType) {
        case 'ChatRequestReceived':
            return '/likes';
        case 'LikedYou':
            return '/likes';
        case 'ProfileViewed':
            return '/profile-views';
        case 'LikesMatched':
            if (typeof payload.chat_session_id === 'number') {
                return `/chat/${payload.chat_session_id}`;
            }
            return '/likes';
        case 'ChatRequestUpdated': {
            if (payload.status === 'Accepted' && typeof payload.chat_session_id === 'number') {
                return `/chat/${payload.chat_session_id}`;
            }
            return '/likes';
        }
        case 'MatchFound':
        case 'ChatMessageReceived':
        case 'ChatEnded':
        case 'ProfileRevealed':
            if (typeof payload.session_id === 'number') {
                return `/chat/${payload.session_id}`;
            }
            if (typeof payload.chat_session_id === 'number') {
                return `/chat/${payload.chat_session_id}`;
            }
            return null;
        case 'AnonymousMessageReceived':
            if (typeof payload.session_id === 'number') {
                return `/anonymous-link/thread/${payload.session_id}`;
            }
            return '/anonymous-link';
        case 'WalletBalanceChanged':
            return '/plans';
        case 'DiscoveryListRefreshed':
            return '/discover';
        case 'ReferralQualified':
        case 'ReferralMilestoneReached':
            return '/referral';
        case 'AiMatchDailyReady':
            return '/ai-match';
        case 'OnboardingIncompleteReminder':
            return '/';
        case 'SupportUserMessageReceived':
        case 'SupportAgentActivity':
            if (typeof payload.session_id === 'number') {
                return `/chat/${payload.session_id}`;
            }
            return '/support/inbox';
        default:
            return null;
    }
}
