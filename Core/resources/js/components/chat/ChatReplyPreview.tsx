import { X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { ChatMessageReplyPreview } from '@/types/api';

interface ChatReplyPreviewProps {
    reply: ChatMessageReplyPreview;
    onClear: () => void;
    className?: string;
    /** Viewer sent the message being quoted */
    isFromSelf?: boolean;
}

export function ChatReplyPreview({
    reply,
    onClear,
    className,
    isFromSelf,
}: ChatReplyPreviewProps) {
    const { t } = useTranslation();

    const label = isFromSelf ? t('chat.replyQuoteYou') : t('chat.replyQuotePartner');
    const trimmed = reply.body?.trim();
    const preview =
        trimmed ||
        (reply.content_type && reply.content_type !== 'Text'
            ? t('chat.replyQuoteMedia')
            : t('chat.replyQuoteEmpty'));

    return (
        <div
            className={cn(
                'mx-3 mb-1.5 flex items-stretch gap-2 overflow-hidden rounded-xl bg-muted/80 py-2 pe-2 ps-2 ring-1 ring-border/80',
                className,
            )}
        >
            <div
                className={cn(
                    'w-[3px] shrink-0 self-stretch rounded-full',
                    isFromSelf ? 'bg-brand' : 'bg-muted-foreground/45',
                )}
                aria-hidden
            />
            <div className="min-w-0 flex-1">
                <p className="text-[11px] font-semibold leading-tight text-brand">{label}</p>
                <p className="mt-0.5 line-clamp-2 text-[13px] leading-snug text-foreground/80">
                    {preview}
                </p>
            </div>
            <button
                type="button"
                onClick={onClear}
                className="shrink-0 self-center rounded-full p-1.5 text-muted-foreground transition-colors hover:bg-background/80 hover:text-foreground"
                aria-label={t('chat.clearReply')}
            >
                <X className="h-4 w-4" />
            </button>
        </div>
    );
}
