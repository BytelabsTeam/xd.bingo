import { useMemo, useState } from 'react';
import { Loader2, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { aiMatchApi, aiMatchListQueryOptions } from '@/api/ai-match';
import { AiMatchCandidateCard } from '@/components/ai-match/AiMatchCandidateCard';
import { AiMatchProfileSheet } from '@/components/ai-match/AiMatchProfileSheet';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';

function formatCountdown(seconds: number): string {
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = seconds % 60;
    return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
}

export function AiMatchPage() {
    const { t } = useTranslation();
    const [selectedUserId, setSelectedUserId] = useState<number | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);

    const { data: meta } = useQuery({
        queryKey: ['ai-match-meta'],
        queryFn: aiMatchApi.meta,
        staleTime: 60_000,
    });

    const {
        data: list,
        isLoading,
        isFetching,
        refetch,
    } = useQuery(aiMatchListQueryOptions());

    const refreshInSeconds = useMemo(() => {
        if (!meta?.expires_at) return null;
        const ends = new Date(meta.expires_at).getTime();
        const now = Date.now();
        return Math.max(0, Math.floor((ends - now) / 1000));
    }, [meta?.expires_at]);

    const handleSelect = (userId: number) => {
        setSelectedUserId(userId);
        setSheetOpen(true);
    };

    return (
        <PageTransition>
            <TopBar
                title={t('aiMatch.title')}
                trailing={
                    <Button
                        variant="ghost"
                        size="sm"
                        className="text-xs"
                        disabled={isFetching}
                        onClick={() => void refetch()}
                    >
                        {t('common.refresh')}
                    </Button>
                }
            />

            <PageScroll className="flex flex-col gap-4 p-4 pb-6">
                <Card className="border-brand/30 bg-gradient-to-br from-brand/10 to-transparent">
                    <CardContent className="flex items-start gap-3 p-4">
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand/15">
                            <Sparkles className="h-5 w-5 text-brand" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="font-semibold">{t('aiMatch.bannerTitle')}</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {meta?.first_period_free || list?.first_period_free
                                    ? t('aiMatch.bannerDescriptionFirstPeriod')
                                    : t('aiMatch.bannerDescription')}
                            </p>
                            {refreshInSeconds != null && (
                                <p className="mt-2 text-xs font-medium text-brand">
                                    {t('aiMatch.resetsIn', { time: formatCountdown(refreshInSeconds) })}
                                </p>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {isLoading ? (
                    <div className="space-y-3">
                        <p className="text-center text-sm text-muted-foreground">
                            {t('aiMatch.generating')}
                        </p>
                        {Array.from({ length: 5 }).map((_, i) => (
                            <Skeleton key={i} className="h-28 w-full rounded-xl" />
                        ))}
                    </div>
                ) : list?.items.length === 0 ? (
                    <Card>
                        <CardContent className="p-6 text-center text-sm text-muted-foreground">
                            {t('aiMatch.empty')}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {list?.items.map((item) => (
                            <AiMatchCandidateCard key={item.id} item={item} onSelect={handleSelect} />
                        ))}
                    </div>
                )}

                {isFetching && !isLoading && (
                    <div className="flex justify-center py-2">
                        <Loader2 className="h-5 w-5 animate-spin text-muted-foreground" />
                    </div>
                )}
            </PageScroll>

            <AiMatchProfileSheet
                userId={selectedUserId}
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                onUnlocked={() => void refetch()}
            />
        </PageTransition>
    );
}
