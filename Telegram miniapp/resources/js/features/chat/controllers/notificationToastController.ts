import { openLikesScreen } from '@/features/stranger/controllers/likesController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { chatThreadPath, routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import { hasOpenSessionChannel } from '../realtime/sessionChannelPresence';
import { useChatStore } from '../state/chatStore';

const MESSAGE_BODY_MAX_CHARS = 72;

function truncateOneLine(text: string, maxChars = MESSAGE_BODY_MAX_CHARS): string {
    const normalized = text.replace(/\s+/g, ' ').trim();
    if (normalized.length <= maxChars) {
        return normalized;
    }
    return `${normalized.slice(0, maxChars).trimEnd()}…`;
}

function resolvePartnerDisplayName(sessionId: number): string | null {
    const chat = useChatStore.getState();
    const fromSession = chat.sessions[sessionId]?.partner?.display_name?.trim();
    if (fromSession) {
        return fromSession;
    }
    const fromInbox = chat.inbox.find((item) => item.session_id === sessionId)?.partner?.display_name?.trim();
    return fromInbox || null;
}

export function showLikedYouNotification(
    notificationId?: number,
    payload: Record<string, unknown> = {},
): void {
    const store = useStrangerStore.getState();
    if (!store.likesEnabled) {
        return;
    }
    store.setLikeNotification({
        id: notificationId ?? Date.now(),
        kind: 'like',
        title: 'کسی لایکت کرده',
        body: 'بزن ببین کیه 👇',
    });
}

/**
 * In-app toast for `.MemberNotificationReceived` with `event_type: ProfileViewed` (contract 6.9.0).
 * Anonymous preview — never put the viewer display name in the toast.
 */
export function showProfileViewedNotification(
    notificationId?: number,
    _payload: Record<string, unknown> = {},
): void {
    const store = useStrangerStore.getState();
    if (!store.profileViewsEnabled) {
        return;
    }
    store.setLikeNotification({
        id: notificationId ?? Date.now(),
        kind: 'profile_view',
        title: 'یکی پروفایلت رو دید',
        body: 'بزن ببین کیه 👇',
    });
}

/**
 * In-app toast for `.MemberNotificationReceived` with `event_type: LikesMatched` (contract 5.11.0).
 * Deep-links to the DirectChat session when `chat_session_id` is present.
 */
export function showLikesMatchedNotification(
    notificationId?: number,
    payload: Record<string, unknown> = {},
): void {
    const store = useStrangerStore.getState();
    if (!store.likesEnabled) {
        return;
    }
    const rawName = typeof payload.from_display_name === 'string'
        ? payload.from_display_name.trim()
        : '';
    const name = rawName !== '' ? rawName : 'کسی';
    const sessionRaw = payload.chat_session_id;
    const sessionId = typeof sessionRaw === 'number' ? sessionRaw : Number(sessionRaw);
    store.setLikeNotification({
        id: notificationId ?? Date.now(),
        kind: 'match',
        title: 'مچ شدید!',
        body: `با ${name} مچ شدید — چت آماده‌ست.`,
        sessionId: Number.isFinite(sessionId) && sessionId > 0 ? sessionId : undefined,
    });
}

/**
 * In-app toast for `.MemberNotificationReceived` with `event_type: ChatMessageReceived`.
 * Payload shape matches Core webhook `data` (no display_name).
 */
export function showChatMessageNotification(
    payload: Record<string, unknown>,
    notificationId?: number,
): void {
    const sessionId = typeof payload.session_id === 'number' ? payload.session_id : Number(payload.session_id);
    if (!Number.isFinite(sessionId) || sessionId <= 0) {
        return;
    }

    const contentType = typeof payload.content_type === 'string' ? payload.content_type : '';
    if (contentType === 'System') {
        return;
    }

    const senderId = typeof payload.sender_id === 'number' ? payload.sender_id : Number(payload.sender_id);
    const me = useChatStore.getState().currentUserId;
    if (me != null && Number.isFinite(senderId) && senderId === me) {
        return;
    }

    if (hasOpenSessionChannel(sessionId)) {
        return;
    }

    const title = resolvePartnerDisplayName(sessionId) ?? 'پیام جدید';
    let body: string;
    if (contentType === 'Media') {
        body = 'عکس فرستاد';
    } else {
        const raw = typeof payload.body === 'string' ? payload.body : '';
        const truncated = truncateOneLine(raw);
        body = truncated || 'پیام جدید';
    }

    useStrangerStore.getState().setLikeNotification({
        id: notificationId ?? Date.now(),
        kind: 'message',
        title,
        body,
        sessionId,
    });
}

export function dismissAppNotification(): void {
    useStrangerStore.getState().setLikeNotification(null);
}

export function openFromNotification(): void {
    const notification = useStrangerStore.getState().likeNotification;
    dismissAppNotification();
    if (!notification) {
        return;
    }
    if (
        (notification.kind === 'message' || notification.kind === 'match')
        && notification.sessionId != null
    ) {
        navigateTo(chatThreadPath(notification.sessionId));
        return;
    }
    if (notification.kind === 'match') {
        navigateTo(routes.chatInbox);
        return;
    }
    if (notification.kind === 'profile_view') {
        openLikesScreen({ tab: 'views' });
        return;
    }
    openLikesScreen();
}
