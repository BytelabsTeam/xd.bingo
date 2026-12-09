import { ThumbsUp } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn, formatTime } from '@/lib/utils';
import type { AnonymousLinkMessage } from '@/types/api';

interface AnonymousMessageBubbleProps {
    message: AnonymousLinkMessage;
    isRecipient: boolean;
    locale: string;
    onReveal?: (messageId: number) => void;
    onLike?: (messageId: number) => void;
    revealing?: boolean;
}

export function AnonymousMessageBubble({
    message,
    isRecipient,
    locale,
    onReveal,
    onLike,
    revealing = false,
}: AnonymousMessageBubbleProps) {
    const { t } = useTranslation();
    const isUnseen = isRecipient && !message.seen_at;
    const isOutgoing = !isRecipient;

    return (
        <div className={cn('flex flex-col gap-1', isOutgoing ? 'items-end' : 'items-start')}>
            {message.anonymous_alias && !isOutgoing && (
                <span className="px-1 text-[10px] font-medium text-muted-foreground">
                    {message.anonymous_alias}
                </span>
            )}
            <div
                className={cn(
                    'relative max-w-[85%] rounded-2xl px-4 py-2.5 text-sm',
                    isOutgoing
                        ? 'rounded-br-md bg-brand text-brand-foreground'
                        : 'rounded-bl-md bg-muted text-foreground',
                )}
            >
                {isUnseen ? (
                    <button
                        type="button"
                        onClick={() => onReveal?.(message.id)}
                        disabled={revealing}
                        className="block w-full text-start"
                    >
                        <span className="select-none blur-sm">{t('anonymousLink.tapToReveal')}</span>
                    </button>
                ) : (
                    <p className="whitespace-pre-wrap break-words">{message.body}</p>
                )}
            </div>
            <div className="flex items-center gap-2 px-1">
                {message.created_at && (
                    <span className="text-[10px] text-muted-foreground">
                        {formatTime(message.created_at, locale)}
                    </span>
                )}
                {isRecipient && message.seen_at && !message.liked_at && onLike && (
                    <button
                        type="button"
                        onClick={() => onLike(message.id)}
                        className="text-muted-foreground transition-colors hover:text-brand"
                        aria-label={t('anonymousLink.like')}
                    >
                        <ThumbsUp className="h-3.5 w-3.5" />
                    </button>
                )}
                {message.liked_at && (
                    <ThumbsUp className="h-3.5 w-3.5 fill-brand text-brand" />
                )}
            </div>
        </div>
    );
}
