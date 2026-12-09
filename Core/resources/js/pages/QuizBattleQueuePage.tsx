import { useEffect, useRef, useState } from 'react';
import { Loader2, Swords, UserRound } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { quizBattleMatchApi } from '@/api/quiz-battle';
import { TopBar } from '@/components/layout/TopBar';
import { PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/hooks/useAuth';
import { useQuizBattleMatchPolling } from '@/hooks/useQuizBattleMatchPolling';
import { useToast } from '@/components/ui/toast';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { Gender } from '@/types/api';

type OpponentGender = Extract<Gender, 'Male' | 'Female'>;

export function QuizBattleQueuePage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const { toast } = useToast();
    const [joining, setJoining] = useState(false);
    const matchedHandledRef = useRef<number | null>(null);

    const { data: status, refetch } = useQuizBattleMatchPolling(true);

    useEffect(() => {
        if (status?.status !== 'matched' || !status.game_session_id) return;
        if (matchedHandledRef.current === status.game_session_id) return;
        matchedHandledRef.current = status.game_session_id;
        toast({ title: t('games.quizBattle.matchFound'), description: t('games.quizBattle.matchFoundHint') });
        navigate(`/games/quiz-battle/${status.game_session_id}`, { replace: true });
    }, [status, navigate, toast, t]);

    const join = async (opponentGender: OpponentGender) => {
        setJoining(true);
        try {
            await quizBattleMatchApi.join(opponentGender);
            await refreshMember();
            await refetch();
            void queryClient.invalidateQueries({ queryKey: ['quiz-battle-match-status'] });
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
            setJoining(false);
        }
    };

    const leave = async () => {
        await quizBattleMatchApi.leave();
        await refetch();
    };

    const searching = status?.status === 'searching';

    return (
        <PageTransition>
            <TopBar title={t('games.quizBattle.title')} backTo="/games" />
            <div className="qb-queue relative flex min-h-[70vh] flex-col items-center justify-center gap-8 overflow-hidden px-4 py-10">
                <div className="qb-queue__glow" aria-hidden />
                <div className="relative z-10 flex flex-col items-center gap-3 text-center">
                    <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-[var(--qb-accent)]/15 text-[var(--qb-accent)]">
                        <Swords className="h-8 w-8" />
                    </div>
                    <h1 className="font-[family-name:var(--font-qb-display)] text-3xl tracking-tight text-[var(--qb-ink)]">
                        {t('games.quizBattle.title')}
                    </h1>
                    <p className="max-w-sm text-sm text-[var(--qb-muted)]">
                        {searching ? t('games.quizBattle.searching') : t('games.quizBattle.queueHint')}
                    </p>
                </div>

                {searching ? (
                    <div className="relative z-10 flex flex-col items-center gap-4">
                        <Loader2 className="h-10 w-10 animate-spin text-[var(--qb-accent)]" />
                        <p className="text-sm text-[var(--qb-muted)]">
                            {status?.opponent_gender === 'Male'
                                ? t('games.quizBattle.searchingMale')
                                : t('games.quizBattle.searchingFemale')}
                        </p>
                        <Button variant="outline" onClick={() => void leave()}>
                            {t('games.leaveQueue')}
                        </Button>
                    </div>
                ) : (
                    <div className="relative z-10 grid w-full max-w-md gap-3 sm:grid-cols-2">
                        <button
                            type="button"
                            disabled={joining}
                            onClick={() => void join('Male')}
                            className="qb-queue__choice group"
                        >
                            <UserRound className="h-6 w-6" />
                            <span>{t('games.quizBattle.opponentMale')}</span>
                        </button>
                        <button
                            type="button"
                            disabled={joining}
                            onClick={() => void join('Female')}
                            className="qb-queue__choice group"
                        >
                            <UserRound className="h-6 w-6" />
                            <span>{t('games.quizBattle.opponentFemale')}</span>
                        </button>
                    </div>
                )}
            </div>
        </PageTransition>
    );
}
