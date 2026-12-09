import { ChatBubbleReplyQuote } from '@/components/chat/ChatBubbleReplyQuote';
import { ChatMediaContent } from '@/components/chat/ChatMediaContent';
import { ChatSendStatus } from '@/components/chat/ChatSendStatus';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { cn, formatTime } from '@/lib/utils';

interface ChatMessageActionPreviewProps {
    message: ChatBubbleMessage;
    locale: string;
    isFirstInGroup: boolean;
    isLastInGroup: boolean;
}

export function ChatMessageActionPreview({
    message,
    locale,
    isFirstInGroup,
    isLastInGroup,
}: ChatMessageActionPreviewProps) {
    const time = formatTime(message.created_at, locale);
    const sendStatusNode =
        message.isOwn && isLastInGroup ? (
            <ChatSendStatus
                sendStatus={message.send_status}
                readState={message.send_status === 'failed' ? undefined : message.read_state}
                className="ms-0.5"
            />
        ) : null;

    const isMediaMessage = message.content_type === 'Media' && message.media_kind != null;

    if (isMediaMessage) {
        return (
            <div className="w-full shadow-xl ring-2 ring-white/20">
                {message.reply_to && (
                    <div className="mb-1 px-1">
                        <ChatBubbleReplyQuote
                            reply={message.reply_to}
                            bubbleIsOwn={message.isOwn}
                        />
                    </div>
                )}
                <ChatMediaContent
                    mediaUrl={message.media_url}
                    mediaKind={message.media_kind!}
                    caption={message.body}
                    isOwn={message.isOwn}
                    isFirstInGroup={isFirstInGroup}
                    isLastInGroup={isLastInGroup}
                    locale={locale}
                    createdAt={message.created_at}
                    isEdited={Boolean(message.is_edited)}
                    readReceipt={sendStatusNode}
                    mediaState={message.media_state}
                    mediaViewMode={message.media_view_mode}
                    mediaViewDurationSeconds={message.media_view_duration_seconds}
                    mediaRecipientState={message.media_recipient_state}
                />
            </div>
        );
    }

    return (
        <div
            className={cn(
                'relative px-3 py-2 text-[15px] leading-[1.35] shadow-xl ring-2 ring-white/20',
                message.isOwn
                    ? cn(
                          'bg-brand text-white',
                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                          isLastInGroup ? 'rounded-be-md rounded-bs-2xl' : 'rounded-b-lg',
                      )
                    : cn(
                          'bg-card text-foreground ring-border',
                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                          isLastInGroup ? 'rounded-bs-md rounded-be-2xl' : 'rounded-b-lg',
                      ),
            )}
        >
            {message.reply_to && (
                <ChatBubbleReplyQuote reply={message.reply_to} bubbleIsOwn={message.isOwn} />
            )}
            <p className="whitespace-pre-wrap break-words pe-14">{message.body}</p>
            <span
                className={cn(
                    'absolute bottom-1.5 end-2.5 inline-flex items-center gap-0.5 text-[11px] tabular-nums',
                    message.isOwn ? 'text-white/65' : 'text-muted-foreground',
                )}
            >
                {time}
                {sendStatusNode}
            </span>
        </div>
    );
}
