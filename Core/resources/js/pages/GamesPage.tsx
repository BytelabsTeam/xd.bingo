import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { gamesApi } from '@/api/games';
import { quizBattleApi } from '@/api/quiz-battle';
import { chatApi } from '@/api/chat';
import { GameStartSheet } from '@/components/games/GameStartSheet';
import { SessionPickerSheet } from '@/components/games/SessionPickerSheet';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/components/ui/toast';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { TruthOrDareMode } from '@/types/api';

export function GamesPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { refreshMember } = useAuth();
    const { toast } = useToast();

    const [sheetOpen, setSheetOpen] = useState(false);
    const [pickerOpen, setPickerOpen] = useState(false);
    const [quizPickerOpen, setQuizPickerOpen] = useState(false);
    const [selectedMode, setSelectedMode] = useState<TruthOrDareMode | null>(null);
    const [starting, setStarting] = useState(false);
    const [sheetError, setSheetError] = useState<string | null>(null);

    const { data: catalog, isLoading } = useQuery({
        queryKey: ['games-catalog'],
        queryFn: gamesApi.catalog,
    });

    const { data: quizSessions, isLoading: quizLoading } = useQuery({
        queryKey: ['quiz-battle-sessions'],
        queryFn: quizBattleApi.sessions,
    });

    const { data: inbox, isLoading: inboxLoading } = useQuery({
        queryKey: ['chat-sessions'],
        queryFn: () => chatApi.listSessions(),
        enabled: pickerOpen || quizPickerOpen,
    });

    const truthOrDare = catalog?.games.find((game) => game.id === 'truth_or_dare');
    const quizBattle = catalog?.games.find((game) => game.id === 'quiz_battle');
    const inProgress = (quizSessions ?? []).filter((g) => g.status === 'active');

    const modes = useMemo(
        () =>
            truthOrDare?.modes.map((mode) => ({
                id: mode.id,
                label: t(mode.name_key),
            })) ?? [],
        [truthOrDare?.modes, t],
    );

    const openSheet = () => {
        setSheetError(null);
        setSelectedMode(modes[0]?.id ?? null);
        setSheetOpen(true);
    };

    const handlePlayWithMatch = () => {
        if (!selectedMode) return;
        setSheetOpen(false);
        navigate(`/games/truth-or-dare/queue?mode=${selectedMode}`);
    };

    const handlePlayInChat = () => {
        setSheetOpen(false);
        setPickerOpen(true);
    };

    const handleStartInSession = async (sessionId: number) => {
        if (!selectedMode) return;
        setStarting(true);
        setSheetError(null);
        try {
            await gamesApi.start(sessionId, selectedMode);
            await refreshMember();
            setPickerOpen(false);
            navigate(`/chat/${sessionId}`);
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                const message = resolveApiErrorMessage(err, t);
                setSheetError(message);
                toast({ title: t('common.error'), description: message, variant: 'destructive' });
            }
        } finally {
            setStarting(false);
        }
    };

    const handleStartQuizInSession = async (sessionId: number) => {
        setStarting(true);
        try {
            const game = await quizBattleApi.start(sessionId);
            await refreshMember();
            setQuizPickerOpen(false);
            navigate(`/games/quiz-battle/${game.id}`);
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setStarting(false);
        }
    };

    return (
        <PageTransition>
            <TopBar title={t('games.title')} />

            <PageScroll className="flex flex-col gap-4 p-4 pb-6">
                {quizLoading ? <Skeleton className="h-24 w-full rounded-xl" /> : null}
                {inProgress.length > 0 ? (
                    <section className="space-y-2">
                        <h2 className="text-sm font-semibold text-muted-foreground">
                            {t('games.quizBattle.inProgress')}
                        </h2>
                        {inProgress.map((game) => (
                            <button
                                key={game.id}
                                type="button"
                                onClick={() => navigate(`/games/quiz-battle/${game.id}`)}
                                className="flex w-full items-center justify-between rounded-xl border border-[oklch(55%_0.12_170)]/40 bg-[oklch(96%_0.03_170)] px-4 py-3 text-start"
                            >
                                <div>
                                    <p className="font-semibold">{t('games.quizBattle.title')}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {t('games.quizBattle.round', {
                                            current: game.current_round ?? 1,
                                            total: game.total_rounds ?? 6,
                                        })}
                                    </p>
                                </div>
                                <span className="text-sm font-medium text-[oklch(45%_0.12_170)]">
                                    {t('games.quizBattle.continue')}
                                </span>
                            </button>
                        ))}
                    </section>
                ) : null}

                {isLoading ? (
                    <Skeleton className="h-40 w-full rounded-xl" />
                ) : (
                    <>
                        {quizBattle ? (
                            <Card className="overflow-hidden border-[oklch(55%_0.12_170)]/30">
                                <CardContent className="p-0">
                                    <div className="flex items-start gap-4 p-4">
                                        <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-[oklch(55%_0.12_170)]/15 text-2xl font-black text-[oklch(40%_0.12_170)]">
                                            QB
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <h2 className="text-lg font-semibold">
                                                {t(quizBattle.name_key)}
                                            </h2>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {t(quizBattle.description_key)}
                                            </p>
                                            <div className="mt-4 flex flex-wrap gap-2">
                                                <Button onClick={() => navigate('/games/quiz-battle/queue')}>
                                                    {t('games.quizBattle.findOpponent')}
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    onClick={() => setQuizPickerOpen(true)}
                                                >
                                                    {t('games.quizBattle.playInChat')}
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ) : null}

                        {truthOrDare ? (
                            <Card className="overflow-hidden border-brand/20">
                                <CardContent className="p-0">
                                    <div className="flex items-start gap-4 p-4">
                                        <img
                                            src={truthOrDare.image_url}
                                            alt=""
                                            className="h-16 w-16 shrink-0 rounded-2xl bg-brand/10 p-2"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <h2 className="text-lg font-semibold">
                                                {t(truthOrDare.name_key)}
                                            </h2>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {t(truthOrDare.description_key)}
                                            </p>
                                            <Button className="mt-4" onClick={openSheet}>
                                                {t('games.play')}
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ) : null}

                        {!quizBattle && !truthOrDare ? (
                            <Card>
                                <CardContent className="p-6 text-center text-sm text-muted-foreground">
                                    {t('games.empty')}
                                </CardContent>
                            </Card>
                        ) : null}
                    </>
                )}
            </PageScroll>

            {truthOrDare ? (
                <GameStartSheet
                    open={sheetOpen}
                    onOpenChange={setSheetOpen}
                    title={t(truthOrDare.name_key)}
                    description={t(truthOrDare.description_key)}
                    modes={modes}
                    selectedMode={selectedMode}
                    onSelectMode={setSelectedMode}
                    onPlayInChat={handlePlayInChat}
                    onPlayWithMatch={handlePlayWithMatch}
                    error={sheetError}
                />
            ) : null}

            <SessionPickerSheet
                open={pickerOpen}
                onOpenChange={setPickerOpen}
                sessions={inbox?.data ?? []}
                loading={inboxLoading}
                starting={starting}
                onSelect={(sessionId) => void handleStartInSession(sessionId)}
            />

            <SessionPickerSheet
                open={quizPickerOpen}
                onOpenChange={setQuizPickerOpen}
                sessions={inbox?.data ?? []}
                loading={inboxLoading}
                starting={starting}
                onSelect={(sessionId) => void handleStartQuizInSession(sessionId)}
            />
        </PageTransition>
    );
}
