import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { MessageContentType } from '@/types/api';

export interface ChatBubbleReplyQuoteData {
    body: string | null;
    content_type?: MessageContentType;
    /** Whether the quoted message was sent by the viewer */
    isFromSelf?: boolean;
}

interface ChatBubbleReplyQuoteProps {
    reply: ChatBubbleReplyQuoteData;
    /** The bubble that contains this quote (not the quoted message) */
    bubbleIsOwn: boolean;
}

function previewText(
    reply: ChatBubbleReplyQuoteData,
    fallbacks: { text: string; media: string },
): string {
    const trimmed = reply.body?.trim();
    if (trimmed) {
        return trimmed;
    }
    if (reply.content_type && reply.content_type !== 'Text') {
        return fallbacks.media;
    }
    return '…';
}

export function ChatBubbleReplyQuote({ reply, bubbleIsOwn }: ChatBubbleReplyQuoteProps) {
    const { t } = useTranslation();

    const label = reply.isFromSelf ? t('chat.replyQuoteYou') : t('chat.replyQuotePartner');
    const text = previewText(reply, {
        text: t('chat.replyQuoteEmpty'),
        media: t('chat.replyQuoteMedia'),
    });

    return (
        <div
            className={cn(
                'mb-2 flex min-w-0 gap-2.5 overflow-hidden rounded-[10px] py-1.5 pe-2.5 ps-2',
                bubbleIsOwn
                    ? 'bg-brand-foreground/[0.12] ring-1 ring-brand-foreground/20'
                    : 'bg-muted/70 ring-1 ring-border/80',
            )}
        >
            <div
                className={cn(
                    'mt-0.5 w-[3px] shrink-0 self-stretch rounded-full',
                    bubbleIsOwn && 'bg-brand-foreground/85',
                    !bubbleIsOwn && reply.isFromSelf && 'bg-brand',
                    !bubbleIsOwn && !reply.isFromSelf && 'bg-muted-foreground/45',
                )}
                aria-hidden
            />
            <div className="min-w-0 flex-1">
                <p
                    className={cn(
                        'truncate text-[11px] font-semibold leading-tight',
                        bubbleIsOwn && 'text-brand-foreground/75',
                        !bubbleIsOwn && reply.isFromSelf && 'text-brand',
                        !bubbleIsOwn && !reply.isFromSelf && 'text-muted-foreground',
                    )}
                >
                    {label}
                </p>
                <p
                    className={cn(
                        'mt-0.5 line-clamp-2 text-[13px] leading-snug',
                        bubbleIsOwn ? 'text-brand-foreground/92' : 'text-foreground/75',
                    )}
                >
                    {text}
                </p>
            </div>
        </div>
    );
}
