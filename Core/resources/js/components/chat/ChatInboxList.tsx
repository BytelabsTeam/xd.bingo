import { Bell, BellOff, Link2, Loader2, MessageCircle, MessageSquare, Pin, Sparkles, UserRound } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { cn, formatDateTime } from '@/lib/utils';
import { resolveEffectivePartnerPresence } from '@/lib/chat-partner-presence-expiry';
import { partnerShowsOnlineIndicator } from '@/lib/chat-partner-presence';
import { useLocale } from '@/hooks/useLocale';
import type { ChatInboxItem, ChatProductLine } from '@/types/api';

interface ChatInboxListProps {
    items: ChatInboxItem[];
    isLoading: boolean;
    onPinToggle: (item: ChatInboxItem) => void;
    pinBusyId: number | null;
    onMuteToggle: (item: ChatInboxItem) => void;
    muteBusyId: number | null;
}

function productIcon(line: ChatProductLine) {
    switch (line) {
        case 'RandomMatch':
            return Sparkles;
        case 'AnonymousLink':
            return Link2;
        case 'DirectRequest':
            return UserRound;
        case 'DirectChat':
            return MessageSquare;
    }
}

function productBadgeKey(line: ChatProductLine): string {
    switch (line) {
        case 'RandomMatch':
            return 'chat.hub.badgeRandom';
        case 'AnonymousLink':
            return 'chat.hub.badgeLink';
        case 'DirectRequest':
            return 'chat.hub.badgeDirectRequest';
        case 'DirectChat':
            return 'chat.hub.badgeDirectChat';
    }
}

export function ChatInboxList({
    items,
    isLoading,
    onPinToggle,
    pinBusyId,
    onMuteToggle,
    muteBusyId,
}: ChatInboxListProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();

    if (isLoading) {
        return (
            <div className="space-y-3">
                {[1, 2, 3, 4].map((i) => (
                    <Skeleton key={i} className="h-[4.5rem] w-full rounded-xl" />
                ))}
            </div>
        );
    }

    if (items.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center gap-3 py-16 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-muted">
                    <MessageCircle className="h-7 w-7 text-muted-foreground" />
                </div>
                <p className="font-medium">{t('chat.hub.emptyTitle')}</p>
                <p className="max-w-xs text-sm text-muted-foreground">{t('chat.hub.emptyDesc')}</p>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            {items.map((item) => {
                const Icon = productIcon(item.product_line);
                const title =
                    item.partner.visibility === 'Revealed' && item.partner.display_name
                        ? item.partner.display_name
                        : item.partner.display_name ?? t('common.anonymous');
                const initial = title.trim().charAt(0) || '?';
                const pinBusy = pinBusyId === item.session_id;
                const muteBusy = muteBusyId === item.session_id;
                const unread = item.unread_count ?? 0;
                const reactionPrefix =
                    item.last_message_reactions_summary?.[0]?.emoji != null
                        ? `${item.last_message_reactions_summary[0].emoji} `
                        : '';
                const previewText = `${reactionPrefix}${item.last_message_preview ?? ''}`;
                const readHint =
                    item.last_message_is_mine && item.last_message_read_state === 'read'
                        ? t('chat.read.seen')
                        : null;
                const showOnline = partnerShowsOnlineIndicator(
                    resolveEffectivePartnerPresence(item.partner.id, item.partner.presence),
                );

                return (
                    <Card
                        key={item.session_id}
                        className={cn(
                            'overflow-hidden transition-shadow hover:shadow-md',
                            item.is_pinned && 'ring-1 ring-brand/20',
                        )}
                    >
                        <CardContent className="flex items-stretch gap-2 p-2.5 ps-3.5">
                            <button
                                type="button"
                                onClick={() => navigate(`/chat/${item.session_id}`)}
                                className="flex min-w-0 flex-1 items-center gap-3 text-start"
                            >
                                <div className="relative shrink-0">
                                    <div
                                        className="flex h-12 w-12 items-center justify-center rounded-full bg-muted text-base font-semibold text-muted-foreground"
                                    >
                                        {initial}
                                    </div>
                                    {showOnline ? (
                                        <span className="absolute bottom-0 end-0 h-3 w-3 rounded-full border-2 border-card bg-emerald-500" />
                                    ) : null}
                                    {unread > 0 && (
                                        <span className="absolute -end-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-white">
                                            {unread > 99 ? '99+' : unread}
                                        </span>
                                    )}
                                </div>
                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center gap-2">
                                        <p
                                            className={cn(
                                                'truncate',
                                                unread > 0 ? 'font-bold' : 'font-semibold',
                                            )}
                                        >
                                            {title}
                                        </p>
                                    </div>
                                    <p
                                        className={cn(
                                            'mt-0.5 truncate text-sm',
                                            unread > 0
                                                ? 'font-medium text-foreground'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {previewText}
                                        {readHint && (
                                            <span className="ms-1 text-[11px] text-muted-foreground">
                                                · {readHint}
                                            </span>
                                        )}
                                    </p>
                                    <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                        <Badge variant="secondary" className="gap-1 text-[10px]">
                                            <Icon className="h-3 w-3" />
                                            {t(productBadgeKey(item.product_line))}
                                        </Badge>
                                        {item.last_message_at && (
                                            <span className="text-[11px] text-muted-foreground">
                                                {formatDateTime(item.last_message_at, locale)}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </button>

                            <button
                                type="button"
                                disabled={muteBusy}
                                aria-pressed={item.is_muted}
                                aria-label={
                                    item.is_muted
                                        ? t('chat.hub.unmuteAction')
                                        : t('chat.hub.muteAction')
                                }
                                title={
                                    item.is_muted
                                        ? t('chat.hub.unmuteAction')
                                        : t('chat.hub.muteAction')
                                }
                                onClick={() => onMuteToggle(item)}
                                className={cn(
                                    'flex w-[4.25rem] shrink-0 flex-col items-center justify-center gap-1 rounded-xl border px-1 py-2 text-center transition-colors active:scale-[0.98]',
                                    item.is_muted
                                        ? 'border-brand/45 bg-brand/12 text-brand'
                                        : 'border-border bg-muted/40 text-muted-foreground hover:border-brand/35 hover:bg-brand/8 hover:text-brand',
                                    muteBusy && 'pointer-events-none opacity-60',
                                )}
                            >
                                {muteBusy ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : item.is_muted ? (
                                    <BellOff className="h-4 w-4" />
                                ) : (
                                    <Bell className="h-4 w-4" />
                                )}
                                <span className="text-[10px] font-semibold leading-tight">
                                    {item.is_muted ? t('chat.hub.unmute') : t('chat.hub.mute')}
                                </span>
                            </button>

                            <button
                                type="button"
                                disabled={pinBusy}
                                aria-pressed={item.is_pinned}
                                aria-label={
                                    item.is_pinned
                                        ? t('chat.hub.unpinAction')
                                        : t('chat.hub.pinAction')
                                }
                                title={
                                    item.is_pinned
                                        ? t('chat.hub.unpinAction')
                                        : t('chat.hub.pinAction')
                                }
                                onClick={() => onPinToggle(item)}
                                className={cn(
                                    'flex w-[4.25rem] shrink-0 flex-col items-center justify-center gap-1 rounded-xl border px-1 py-2 text-center transition-colors active:scale-[0.98]',
                                    item.is_pinned
                                        ? 'border-brand/45 bg-brand/12 text-brand'
                                        : 'border-border bg-muted/40 text-muted-foreground hover:border-brand/35 hover:bg-brand/8 hover:text-brand',
                                    pinBusy && 'pointer-events-none opacity-60',
                                )}
                            >
                                {pinBusy ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Pin
                                        className={cn('h-4 w-4', item.is_pinned && 'fill-current')}
                                    />
                                )}
                                <span className="text-[10px] font-semibold leading-tight">
                                    {item.is_pinned ? t('chat.hub.unpin') : t('chat.hub.pin')}
                                </span>
                            </button>
                        </CardContent>
                    </Card>
                );
            })}
        </div>
    );
}
