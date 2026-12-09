import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { effectiveSendStatus } from '@/lib/chat-outbound-message';
import { isPendingOrFailed } from '@/lib/chat-local-message';
import { buildMessageLookupMaps, resolveMessageReplyPreview } from '@/lib/chat-message-reply';
import type { ChatMessage } from '@/types/api';

const EAGER_IMAGE_MESSAGE_COUNT = 15;

export function mapToBubbleMessages(
    messages: ChatMessage[],
    memberId: number | undefined,
): ChatBubbleMessage[] {
    const { byId, byClientId } = buildMessageLookupMaps(messages);
    const eagerImageIds = new Set(
        messages
            .filter((message) => message.content_type === 'Media' && message.media_kind === 'Image')
            .slice(-EAGER_IMAGE_MESSAGE_COUNT)
            .map((message) => message.id),
    );

    return messages.map((m) => {
        const replyPreview = resolveMessageReplyPreview(m, byId, byClientId);

        return {
            id: m.id,
            sender_id: m.sender_id,
            content_type: m.content_type,
            body: m.body,
            media_kind: m.media_kind,
            media_ref: m.media_ref,
            media_url: m.media_url,
            thumbnail_url: m.thumbnail_url,
            media_view_mode: m.media_view_mode,
            media_view_duration_seconds: m.media_view_duration_seconds,
            media_state: m.media_state,
            media_recipient_state: m.media_recipient_state,
            system_event: m.system_event,
            created_at: m.created_at,
            edited_at: m.edited_at ?? null,
            is_edited: Boolean(m.is_edited ?? m.edited_at),
            isOwn: m.sender_id === memberId,
            eagerImageLoad: eagerImageIds.has(m.id),
            reactions: m.reactions,
            read_state: isPendingOrFailed(m) ? undefined : m.read_state,
            is_read: m.is_read,
            send_status: effectiveSendStatus(m),
            send_error: m.send_error,
            client_message_id: m.client_message_id,
            metadata: m.metadata ?? null,
            reply_to: replyPreview
                ? {
                      id: replyPreview.id,
                      sender_id: replyPreview.sender_id,
                      body: replyPreview.body,
                      content_type: replyPreview.content_type,
                      isFromSelf:
                          replyPreview.sender_id != null && replyPreview.sender_id === memberId,
                  }
                : null,
        };
    });
}
