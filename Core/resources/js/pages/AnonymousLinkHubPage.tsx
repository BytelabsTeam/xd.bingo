import { useState } from 'react';
import { Copy, Inbox, Link2, RefreshCw, Send } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { anonymousLinkApi } from '@/api/anonymous-link';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { AnonymousThreadList } from '@/components/anonymous-link/AnonymousThreadList';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { cn } from '@/lib/utils';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';

type Tab = 'inbox' | 'outbox';

export function AnonymousLinkHubPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [tab, setTab] = useState<Tab>('inbox');
    const [regenerateOpen, setRegenerateOpen] = useState(false);
    const [regenerating, setRegenerating] = useState(false);

    const { data: myLink, isLoading: linkLoading } = useQuery({
        queryKey: ['anonymous-link-my'],
        queryFn: () => anonymousLinkApi.myLink(false),
    });

    const { data: inbox = [], isLoading: inboxLoading } = useQuery({
        queryKey: ['anonymous-link-inbox'],
        queryFn: anonymousLinkApi.inbox,
    });

    const { data: outbox = [], isLoading: outboxLoading } = useQuery({
        queryKey: ['anonymous-link-outbox'],
        queryFn: anonymousLinkApi.outbox,
    });

    const copyLink = async () => {
        if (!myLink?.url) return;
        await navigator.clipboard.writeText(myLink.url);
        toast({ title: t('anonymousLink.linkCopied') });
    };

    const handleRegenerate = async () => {
        setRegenerating(true);
        try {
            await anonymousLinkApi.myLink(true);
            void queryClient.invalidateQueries({ queryKey: ['anonymous-link-my'] });
            toast({ title: t('anonymousLink.regenerated') });
            setRegenerateOpen(false);
        } catch {
            toast({ title: t('common.error'), variant: 'destructive' });
        } finally {
            setRegenerating(false);
        }
    };

    const threads = tab === 'inbox' ? inbox : outbox;
    const threadsLoading = tab === 'inbox' ? inboxLoading : outboxLoading;

    return (
        <PageTransition>
            <TopBar title={t('anonymousLink.title')} />

            <PageScroll className="flex flex-col gap-6 p-6">
                <Card className="border-brand/20 bg-brand/5">
                    <CardContent className="space-y-4 p-5">
                        <div className="flex items-center gap-3">
                            <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-brand/15">
                                <Link2 className="h-5 w-5 text-brand" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                    {t('anonymousLink.myLink')}
                                </p>
                                {linkLoading ? (
                                    <Skeleton className="mt-1 h-5 w-full" />
                                ) : (
                                    <p className="truncate font-mono text-sm">{myLink?.url}</p>
                                )}
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" onClick={() => void copyLink()} disabled={!myLink}>
                                <Copy className="h-4 w-4" />
                                {t('anonymousLink.copy')}
                            </Button>
                            <Button variant="outline" size="sm" onClick={() => setRegenerateOpen(true)}>
                                <RefreshCw className="h-4 w-4" />
                                {t('anonymousLink.regenerate')}
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <div className="grid grid-cols-2 gap-2 rounded-xl bg-muted/50 p-1">
                    {(['inbox', 'outbox'] as const).map((key) => (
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
                            {key === 'inbox' ? (
                                <Inbox className="h-4 w-4" />
                            ) : (
                                <Send className="h-4 w-4" />
                            )}
                            {t(`anonymousLink.${key}`)}
                        </button>
                    ))}
                </div>

                <AnonymousThreadList
                    threads={threads}
                    isLoading={threadsLoading}
                    emptyTitle={t(`anonymousLink.empty.${tab}`)}
                    emptyDescription={t(`anonymousLink.emptyDesc.${tab}`)}
                    role={tab}
                />
            </PageScroll>

            <ConfirmSheet
                open={regenerateOpen}
                onOpenChange={setRegenerateOpen}
                title={t('anonymousLink.regenerateTitle')}
                description={t('anonymousLink.regenerateDesc')}
                confirmLabel={t('anonymousLink.regenerate')}
                cancelLabel={t('common.cancel')}
                onConfirm={() => void handleRegenerate()}
                confirming={regenerating}
            />
        </PageTransition>
    );
}
