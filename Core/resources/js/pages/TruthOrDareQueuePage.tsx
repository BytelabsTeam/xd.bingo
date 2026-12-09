import { useEffect, useMemo, useRef, useState } from 'react';
import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { truthOrDareMatchApi } from '@/api/truth-or-dare-match';
import { TopBar } from '@/components/layout/TopBar';
import { PageTransition } from '@/components/layout/PageTransition';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { Button } from '@/components/ui/button';
import { useTruthOrDareMatchPolling } from '@/hooks/useTruthOrDareMatchPolling';
import { useAuth } from '@/hooks/useAuth';
import { useLocale } from '@/hooks/useLocale';
import { useToast } from '@/components/ui/toast';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { formatTime } from '@/lib/utils';
import type { TruthOrDareMode } from '@/types/api';

const MODES: TruthOrDareMode[] = ['with_moderator', 'users_ask_each_other'];

function parseMode(value: string | null): TruthOrDareMode | null {
    if (value && MODES.includes(value as TruthOrDareMode)) {
        return value as TruthOrDareMode;
    }
    return null;
}

export function TruthOrDareQueuePage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const { locale } = useLocale();
    const { toast } = useToast();

    const initialMode = parseMode(searchParams.get('mode'));
    const [mode, setMode] = useState<TruthOrDareMode | null>(initialMode);
    const [joining, setJoining] = useState(false);
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);
    const matchedHandledRef = useRef<number | null>(null);

    const { data: status, refetch: refetchStatus } = useTruthOrDareMatchPolling(true);
    const isSearching = status?.state === 'searching';
    const isMatched = status?.state === 'matched';

    useEffect(() => {
        if (status?.mode && !mode) {
            setMode(status.mode);
        }
    }, [status?.mode, mode]);

    useEffect(() => {
        if (!isMatched || !status?.session_id) return;
        if (matchedHandledRef.current === status.session_id) return;

        matchedHandledRef.current = status.session_id;
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        toast({
            title: t('games.matchFound'),
            description: t('games.matchFoundHint'),
        });
    }, [isMatched, status?.session_id, queryClient, toast, t]);

    const modeLabel = (value: TruthOrDareMode) => {
        switch (value) {
            case 'with_moderator':
                return t('games.truthOrDare.modeWithModerator');
            case 'users_ask_each_other':
                return t('games.truthOrDare.modeUsersAsk');
        }
    };

    const handleJoin = async () => {
        if (!mode) return;
        setJoining(true);
        try {
            await truthOrDareMatchApi.join(mode);
            await refreshMember();
            await refetchStatus();
            queryClient.invalidateQueries({ queryKey: ['truth-or-dare-match-status'] });
        } catch (err) {
            if (isPlanGateError(err)) {
                setPlanGateError(err);
                setPlanGateOpen(true);
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setJoining(false);
        }
    };

    const handleLeave = async () => {
        try {
            await truthOrDareMatchApi.leave();
            await refetchStatus();
        } catch {
            toast({ title: t('common.error'), variant: 'destructive' });
        }
    };

    const selectedModeLabel = useMemo(() => (mode ? modeLabel(mode) : ''), [mode, t]);

    if (isMatched && status?.session_id) {
        const sessionId = status.session_id;
        return (
            <PageTransition>
                <TopBar title={t('games.truthOrDare.title')} onBack={() => navigate('/games')} />
                <div className="flex flex-1 flex-col items-center justify-center gap-6 px-6 pb-12">
                    <div className="flex h-20 w-20 items-center justify-center rounded-full bg-brand/15">
                        <span className="text-3xl">✓</span>
                    </div>
                    <div className="text-center">
                        <h2 className="text-xl font-semibold">{t('games.matchFound')}</h2>
                        <p className="mt-2 text-sm text-muted-foreground">{t('games.matchFoundHint')}</p>
                    </div>
                    <div className="flex w-full max-w-xs flex-col gap-3">
                        <Button size="lg" onClick={() => navigate(`/chat/${sessionId}`)}>
                            {t('chat.hub.openActive')}
                        </Button>
                        <Button variant="outline" onClick={() => navigate('/games')}>
                            {t('games.backToGames')}
                        </Button>
                    </div>
                </div>
            </PageTransition>
        );
    }

    if (isSearching) {
        const joinedAt = status?.joined_at;
        return (
            <PageTransition>
                <TopBar title={t('games.truthOrDare.title')} onBack={() => navigate('/games')} />
                <div className="flex flex-1 flex-col items-center justify-center gap-8 px-6 pb-12">
                    <div className="relative flex h-32 w-32 items-center justify-center">
                        <span className="absolute h-32 w-32 animate-ping rounded-full bg-brand/10" />
                        <span className="absolute h-24 w-24 animate-pulse rounded-full bg-brand/15" />
                        <Loader2 className="relative h-10 w-10 animate-spin text-brand" />
                    </div>
                    <div className="text-center">
                        <h2 className="text-xl font-semibold">{t('games.searching')}</h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {selectedModeLabel}
                        </p>
                        {joinedAt ? (
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t('match.waitingSince', { time: formatTime(joinedAt, locale) })}
                            </p>
                        ) : null}
                    </div>
                    <Button variant="outline" onClick={() => void handleLeave()} className="w-full max-w-xs">
                        {t('games.leaveQueue')}
                    </Button>
                </div>
            </PageTransition>
        );
    }

    return (
        <PageTransition>
            <TopBar title={t('games.truthOrDare.title')} onBack={() => navigate('/games')} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <p className="mb-3 text-sm font-medium">{t('games.selectMode')}</p>
                    <div className="flex flex-wrap gap-2">
                        {MODES.map((item) => (
                            <button
                                key={item}
                                type="button"
                                onClick={() => setMode(item)}
                                className={`rounded-full px-4 py-2 text-sm font-medium transition-colors ${
                                    mode === item
                                        ? 'bg-brand text-white shadow-sm'
                                        : 'bg-card text-foreground ring-1 ring-border hover:bg-muted'
                                }`}
                            >
                                {modeLabel(item)}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="mt-auto">
                    <Button className="w-full" size="lg" disabled={!mode || joining} onClick={() => void handleJoin()}>
                        {joining ? t('games.joining') : t('games.joinQueue')}
                    </Button>
                </div>
            </div>

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </PageTransition>
    );
}
