import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { Download, MessageSquare, Pin, RefreshCw } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { AdminEmptyState } from '@/components/admin/AdminDataTable';
import { AdminPagination } from '@/components/admin/AdminPagination';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { cn, formatCoins, formatDateTime } from '@/lib/utils';
import type { AdminMemberChatMessage, AdminMemberSessionRow } from '@/types/admin';
import type { ChatProductLine } from '@/types/api';
import { Member360LikesSection } from './Member360LikesSection';
import { Member360ProfileViewsSection } from './Member360ProfileViewsSection';
import { Member360StatBars } from './Member360StatBars';

const PRODUCT_LINES: ChatProductLine[] = [
    'RandomMatch',
    'DirectRequest',
    'DirectChat',
    'AnonymousLink',
    'Support',
];

interface Member360InteractionTabProps {
    userId: number;
}

export function Member360InteractionTab({ userId }: Member360InteractionTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [sessionPage, setSessionPage] = useState(1);
    const [selectedSessionId, setSelectedSessionId] = useState<number | null>(null);
    const bottomRef = useRef<HTMLDivElement>(null);

    const engagementQuery = useQuery({
        queryKey: ['admin-member-insights-engagement', userId],
        queryFn: () => adminMembersApi.insightsEngagement(userId),
        enabled: userId > 0,
    });

    const sessionsQuery = useQuery({
        queryKey: ['admin-member-sessions', userId, sessionPage],
        queryFn: () => adminMembersApi.sessions(userId, sessionPage),
        enabled: userId > 0,
    });

    const messagesQuery = useQuery({
        queryKey: ['admin-member-session-messages', userId, selectedSessionId],
        queryFn: async () => {
            const response = await adminMembersApi.sessionMessages(userId, selectedSessionId!, {
                per_page: 100,
            });

            return response.data;
        },
        enabled: userId > 0 && selectedSessionId != null,
    });

    const engagement = engagementQuery.data?.engagement;
    const sessions = sessionsQuery.data?.data ?? [];
    const selectedSession = sessions.find((row) => row.session_id === selectedSessionId) ?? null;
    const messages = messagesQuery.data ?? [];

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length, selectedSessionId]);

    const barItems = PRODUCT_LINES.map((line) => ({
        label: t(`admin.member360.productLine.${line}`, { defaultValue: line }),
        value: engagement?.sessions_by_product_line?.[line] ?? 0,
    }));

    if (engagementQuery.isLoading && !engagement) {
        return <Skeleton className="h-96 w-full rounded-xl" />;
    }

    return (
        <div className="space-y-6">
            {engagement && (
                <>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <AdminStatCard
                            title={t('admin.member360.stats.messagesReceived')}
                            value={formatCoins(engagement.messages_received, locale)}
                            icon={MessageSquare}
                        />
                        <AdminStatCard
                            title={t('admin.member360.stats.pinned')}
                            value={formatCoins(engagement.pinned_sessions, locale)}
                            icon={Pin}
                        />
                        <AdminStatCard
                            title={t('admin.member360.stats.active30d')}
                            value={engagement.is_active_30d ? t('admin.member360.yes') : t('admin.member360.no')}
                            subtitle={t('admin.member360.stats.active7d', {
                                value: engagement.is_active_7d ? t('admin.member360.yes') : t('admin.member360.no'),
                            })}
                            icon={MessageSquare}
                        />
                    </div>

                    <Card>
                        <CardHeader>
                            <h3 className="font-semibold">{t('admin.member360.sessionsByProductLine')}</h3>
                        </CardHeader>
                        <CardContent>
                            <Member360StatBars items={barItems} />
                        </CardContent>
                    </Card>
                </>
            )}

            <Member360LikesSection
                userId={userId}
                onOpenSession={(sessionId) => setSelectedSessionId(sessionId)}
            />

            <Member360ProfileViewsSection
                userId={userId}
                onOpenSession={(sessionId) => setSelectedSessionId(sessionId)}
            />

            <div className="flex min-h-[28rem] overflow-hidden rounded-xl border border-border bg-card">
                <aside
                    className={cn(
                        'flex w-full shrink-0 flex-col border-border lg:w-[20rem] lg:border-e',
                        selectedSessionId != null && 'hidden lg:flex',
                    )}
                >
                    <div className="border-b border-border px-4 py-3">
                        <h3 className="font-semibold">{t('admin.member360.interaction.sessions')}</h3>
                        <p className="text-xs text-muted-foreground">
                            {t('admin.member360.interaction.sessionsHint')}
                        </p>
                    </div>
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {sessionsQuery.isLoading ? (
                            <div className="space-y-2 p-3">
                                {Array.from({ length: 5 }).map((_, i) => (
                                    <Skeleton key={i} className="h-14 w-full" />
                                ))}
                            </div>
                        ) : sessions.length === 0 ? (
                            <div className="p-4">
                                <AdminEmptyState message={t('admin.member360.noSessions')} />
                            </div>
                        ) : (
                            <ul>
                                {sessions.map((row) => (
                                    <SessionListItem
                                        key={row.session_id}
                                        row={row}
                                        active={row.session_id === selectedSessionId}
                                        onSelect={() => setSelectedSessionId(row.session_id)}
                                    />
                                ))}
                            </ul>
                        )}
                    </div>
                    {sessionsQuery.data?.meta && (
                        <div className="border-t border-border p-2">
                            <AdminPagination
                                meta={sessionsQuery.data.meta}
                                onPageChange={setSessionPage}
                            />
                        </div>
                    )}
                </aside>

                <div
                    className={cn(
                        'flex min-w-0 flex-1 flex-col',
                        selectedSessionId == null && 'hidden lg:flex',
                    )}
                >
                    {selectedSessionId == null ? (
                        <div className="flex flex-1 items-center justify-center p-6 text-sm text-muted-foreground">
                            {t('admin.member360.interaction.selectSession')}
                        </div>
                    ) : (
                        <>
                            <header className="flex items-center gap-2 border-b border-border px-3 py-2.5">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="lg:hidden"
                                    onClick={() => setSelectedSessionId(null)}
                                >
                                    {t('common.back')}
                                </Button>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-semibold">
                                        #{selectedSessionId}
                                        {selectedSession?.partner
                                            ? ` · ${selectedSession.partner.display_name ?? `#${selectedSession.partner.id}`}`
                                            : ''}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {selectedSession?.product_line ?? '—'}
                                        {selectedSession?.status ? ` · ${selectedSession.status}` : ''}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => void messagesQuery.refetch()}
                                    aria-label={t('common.refresh')}
                                >
                                    <RefreshCw className="h-4 w-4" />
                                </Button>
                            </header>
                            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto bg-muted/20 p-3 sm:p-4">
                                {messagesQuery.isLoading ? (
                                    <Skeleton className="h-48 w-full" />
                                ) : messages.length === 0 ? (
                                    <AdminEmptyState message={t('admin.member360.interaction.noMessages')} />
                                ) : (
                                    messages.map((message) => (
                                        <InteractionMessageBubble key={message.id} message={message} />
                                    ))
                                )}
                                <div ref={bottomRef} />
                            </div>
                            <div className="border-t border-border bg-card px-4 py-2 text-center text-xs text-muted-foreground">
                                {t('admin.member360.interaction.readOnly')}
                            </div>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}

function SessionListItem({
    row,
    active,
    onSelect,
}: {
    row: AdminMemberSessionRow;
    active: boolean;
    onSelect: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <li>
            <button
                type="button"
                onClick={onSelect}
                className={cn(
                    'flex w-full flex-col gap-0.5 border-b border-border px-4 py-3 text-start transition-colors',
                    active ? 'bg-brand/10' : 'hover:bg-muted/60',
                )}
            >
                <div className="flex items-center justify-between gap-2">
                    <span className="truncate text-sm font-medium">
                        {row.partner?.display_name ?? t('common.anonymous')}
                    </span>
                    <Badge variant="secondary" className="shrink-0 text-[10px]">
                        {row.product_line}
                    </Badge>
                </div>
                <span className="text-xs text-muted-foreground">
                    {row.last_message_at ? formatDateTime(row.last_message_at, locale) : '—'}
                </span>
            </button>
        </li>
    );
}

function InteractionMessageBubble({ message }: { message: AdminMemberChatMessage }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const isSelf = message.side === 'self';
    const isDeleted = Boolean(message.deleted_at);
    const name = message.sender?.display_name ?? t('admin.member360.interaction.unknownSender');
    const profilePath = message.sender?.id ? `/admin/members/${message.sender.id}` : null;

    return (
        <div className={cn('flex gap-2', isSelf ? 'flex-row-reverse' : 'flex-row')}>
            <div className="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-muted text-xs font-semibold text-muted-foreground">
                {message.sender?.avatar_url ? (
                    <img src={message.sender.avatar_url} alt="" className="h-full w-full object-cover" />
                ) : (
                    name.trim().charAt(0).toUpperCase() || '?'
                )}
            </div>
            <div
                className={cn(
                    'max-w-[min(100%,28rem)] space-y-1.5 rounded-2xl px-3.5 py-2.5',
                    isSelf
                        ? 'rounded-tr-md bg-brand text-brand-foreground'
                        : 'rounded-tl-md bg-card text-foreground shadow-sm',
                    isDeleted && 'opacity-60',
                )}
            >
                <div className={cn('flex flex-wrap items-center gap-2', isSelf ? 'justify-end' : 'justify-start')}>
                    {profilePath ? (
                        <Link
                            to={profilePath}
                            className={cn(
                                'text-xs font-semibold hover:underline',
                                isSelf ? 'text-brand-foreground/90' : 'text-foreground',
                            )}
                        >
                            {name}
                        </Link>
                    ) : (
                        <span className="text-xs font-semibold">{name}</span>
                    )}
                    {isDeleted && (
                        <Badge variant="outline" className="h-5 px-1.5 text-[10px]">
                            {t('admin.member360.interaction.deleted')}
                        </Badge>
                    )}
                </div>

                {message.body && (
                    <p
                        className={cn(
                            'whitespace-pre-wrap break-words text-sm leading-relaxed',
                            isDeleted && 'line-through',
                        )}
                    >
                        {message.body}
                    </p>
                )}

                {message.media_url && (
                    <div className="space-y-2">
                        {(message.media_kind === 'Image' || message.thumbnail_url) && (
                            <a
                                href={message.media_url}
                                target="_blank"
                                rel="noreferrer"
                                className="block overflow-hidden rounded-lg"
                            >
                                <img
                                    src={message.thumbnail_url ?? message.media_url}
                                    alt=""
                                    className="max-h-56 w-full object-cover"
                                />
                            </a>
                        )}
                        {message.media_kind === 'Video' && !message.thumbnail_url && (
                            <video src={message.media_url} controls className="max-h-56 w-full rounded-lg" />
                        )}
                        <Button
                            asChild
                            size="sm"
                            variant={isSelf ? 'secondary' : 'outline'}
                            className="h-8 gap-1.5"
                        >
                            <a href={message.media_url} download target="_blank" rel="noreferrer">
                                <Download className="h-3.5 w-3.5" />
                                {t('admin.member360.interaction.downloadMedia')}
                            </a>
                        </Button>
                    </div>
                )}

                {message.created_at && (
                    <p
                        className={cn(
                            'text-[10px]',
                            isSelf ? 'text-brand-foreground/70' : 'text-muted-foreground',
                        )}
                    >
                        {formatDateTime(message.created_at, locale)}
                    </p>
                )}
            </div>
        </div>
    );
}
