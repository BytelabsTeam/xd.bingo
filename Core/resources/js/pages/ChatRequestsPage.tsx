import { useState } from 'react';
import { ChevronDown, Inbox, RefreshCw, Send } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { chatRequestsApi } from '@/api/chat-requests';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { ChatRequestCard } from '@/components/chat-requests/ChatRequestCard';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { cn } from '@/lib/utils';
import type { ChatRequestStatus } from '@/types/api';

type Tab = 'incoming' | 'outgoing';

const TERMINAL_OUTGOING: ChatRequestStatus[] = ['Rejected', 'Cancelled', 'Expired', 'Accepted'];

function formatTabCount(count: number): string {
    return count > 9 ? '9+' : String(count);
}

export function ChatRequestsPage() {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const [tab, setTab] = useState<Tab>('incoming');
    const [pastOpen, setPastOpen] = useState(false);

    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    const { data: pending, isLoading: pendingLoading, refetch: refetchPending } = useQuery({
        queryKey: ['chat-requests-pending'],
        queryFn: chatRequestsApi.pending,
        refetchInterval: wsConnected ? false : 60_000,
    });

    const { data: incoming = [], isLoading: incomingLoading, refetch: refetchIncoming } = useQuery({
        queryKey: ['chat-requests-incoming'],
        queryFn: chatRequestsApi.incoming,
    });

    const { data: outgoing = [], isLoading: outgoingLoading, refetch: refetchOutgoing } = useQuery({
        queryKey: ['chat-requests-outgoing'],
        queryFn: chatRequestsApi.outgoing,
    });

    const refresh = () => {
        void refetchPending();
        void refetchIncoming();
        void refetchOutgoing();
        void queryClient.invalidateQueries({ queryKey: ['chat-requests-pending'] });
    };

    const pendingIncoming = pending?.incoming ?? [];
    const pendingOutgoing = pending?.outgoing ?? [];
    const pendingIncomingIds = new Set(pendingIncoming.map((r) => r.id));
    const pendingOutgoingIds = new Set(pendingOutgoing.map((r) => r.id));

    const otherIncoming = incoming.filter((r) => !pendingIncomingIds.has(r.id));
    const pastOutgoing = outgoing.filter(
        (r) => TERMINAL_OUTGOING.includes(r.status) && !pendingOutgoingIds.has(r.id),
    );

    const isLoading =
        pendingLoading || (tab === 'incoming' ? incomingLoading : outgoingLoading);

    const incomingBadge = pendingIncoming.length;
    const outgoingBadge = pendingOutgoing.length;
    const limits = pending?.limits;

    return (
        <PageTransition>
            <TopBar
                title={t('requests.title')}
                trailing={
                    <Button variant="ghost" size="icon" onClick={refresh} aria-label={t('requests.refresh')}>
                        <RefreshCw className="h-4 w-4" />
                    </Button>
                }
            />

            <PageScroll className="flex flex-col gap-4 p-6">
                <div className="grid grid-cols-2 gap-2 rounded-xl bg-muted/50 p-1">
                    {(['incoming', 'outgoing'] as const).map((key) => {
                        const count = key === 'incoming' ? incomingBadge : outgoingBadge;
                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setTab(key)}
                                className={cn(
                                    'flex items-center justify-center gap-2 rounded-lg py-2.5 text-sm font-medium transition-colors',
                                    tab === key
                                        ? 'bg-card text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {key === 'incoming' ? (
                                    <Inbox className="h-4 w-4" />
                                ) : (
                                    <Send className="h-4 w-4" />
                                )}
                                <span>{t(`requests.${key}`)}</span>
                                {count > 0 && (
                                    <span className="rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-bold text-brand-foreground">
                                        {formatTabCount(count)}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {isLoading ? (
                    <div className="space-y-3">
                        {[1, 2].map((i) => (
                            <Skeleton key={i} className="h-28 w-full rounded-xl" />
                        ))}
                    </div>
                ) : tab === 'incoming' ? (
                    pendingIncoming.length === 0 && otherIncoming.length === 0 ? (
                        <EmptyState tab="incoming" />
                    ) : (
                        <div className="space-y-3">
                            {pendingIncoming.map((request) => (
                                <ChatRequestCard
                                    key={request.id}
                                    request={request}
                                    tab="incoming"
                                    highlighted
                                />
                            ))}
                            {otherIncoming.map((request) => (
                                <ChatRequestCard key={request.id} request={request} tab="incoming" />
                            ))}
                        </div>
                    )
                ) : (
                    <>
                        {limits && (
                            <div
                                className={cn(
                                    'rounded-xl border px-4 py-3 text-sm',
                                    limits.can_send
                                        ? 'border-border bg-muted/40 text-muted-foreground'
                                        : 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-300',
                                )}
                            >
                                <p className="font-medium text-foreground">
                                    {t('requests.limitBanner', {
                                        count: limits.outgoing_pending_count,
                                        max: limits.max_outgoing_pending,
                                    })}
                                </p>
                                {!limits.can_send && (
                                    <p className="mt-1 text-xs">{t('requests.limitReachedHint')}</p>
                                )}
                            </div>
                        )}

                        {pendingOutgoing.length === 0 && pastOutgoing.length === 0 ? (
                            <EmptyState tab="outgoing" />
                        ) : (
                            <div className="space-y-3">
                                {pendingOutgoing.map((request) => (
                                    <ChatRequestCard key={request.id} request={request} tab="outgoing" />
                                ))}

                                {pastOutgoing.length > 0 && (
                                    <div className="pt-1">
                                        <button
                                            type="button"
                                            onClick={() => setPastOpen((open) => !open)}
                                            className="flex w-full items-center justify-between rounded-lg px-1 py-2 text-sm font-medium text-muted-foreground hover:text-foreground"
                                        >
                                            <span>{t('requests.pastRequests')}</span>
                                            <ChevronDown
                                                className={cn(
                                                    'h-4 w-4 transition-transform',
                                                    pastOpen && 'rotate-180',
                                                )}
                                            />
                                        </button>
                                        {pastOpen && (
                                            <div className="mt-2 space-y-3">
                                                {pastOutgoing.map((request) => (
                                                    <ChatRequestCard
                                                        key={request.id}
                                                        request={request}
                                                        tab="outgoing"
                                                    />
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}
                    </>
                )}
            </PageScroll>
        </PageTransition>
    );
}

function EmptyState({ tab }: { tab: Tab }) {
    const { t } = useTranslation();
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-2 py-12 text-center">
            <p className="font-medium">{t(`requests.empty.${tab}`)}</p>
            <p className="text-sm text-muted-foreground">{t(`requests.emptyDesc.${tab}`)}</p>
        </div>
    );
}
