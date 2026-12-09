import { startDirectMessage } from '@/features/chat/controllers/chatController';
import { getProfileViewCache, putProfileViewCache } from '@/platform/lib/profileViewCache';
import type { ExtendedProfile } from '../state/strangerStore';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../state/strangerStore';

export const DIRECT_MESSAGE_MAX_LENGTH = 5000;

export function openDirectMessageModal(target: {
    userId: number;
    displayName: string;
    isVerified: boolean;
}): void {
    if (!requirePrimaryFaceReady()) {
        return;
    }
    useStrangerStore.getState().openDirectMessageModal(target);
}

export function closeDirectMessageModal(): void {
    useStrangerStore.getState().closeDirectMessageModal();
}

/**
 * Send the first direct message (paid DirectChat — starts pending until recipient
 * accepts, contract 5.21.0). Stay on discovery/profile: toast success, close the
 * modal, and flip the chat CTA to "باز کردن گفتگو". While pending, further
 * messages use POST /direct-chat/messages via the resend CTA — not the normal
 * composer / WS send.
 */
export async function sendDirectMessage(): Promise<void> {
    const store = useStrangerStore.getState();
    const target = store.directMessageTarget;
    const body = store.directMessageBody.trim();

    if (!target || !body || store.directMessageSending) {
        return;
    }

    store.setDirectMessageSending(true);
    try {
        const sessionId = await startDirectMessage(target.userId, body);
        if (sessionId) {
            store.markUserAsChatPartner(target.userId, sessionId);

            const cached = getProfileViewCache(target.userId);
            if (cached) {
                putProfileViewCache(target.userId, {
                    ...cached,
                    chat_session_id: sessionId,
                    chat_session: { session_id: sessionId },
                } as ExtendedProfile);
            }

            store.closeDirectMessageModal();
            store.showToast('پیام ارسال شد.', 'success');
        } else {
            store.setDirectMessageSending(false);
        }
    } catch (error) {
        store.setDirectMessageSending(false);
        throw error;
    }
}
