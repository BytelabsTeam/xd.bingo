import { useEffect, useMemo, useRef, useState, useTransition } from 'react';
import { MessageCircle, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { quizBattleApi } from '@/api/quiz-battle';
import { chatApi } from '@/api/chat';
import { Button } from '@/components/ui/button';
import { QuizBattleAvatar } from '@/components/games/quiz-battle/QuizBattleAvatar';
import { QuizBattleCategoryWheel } from '@/components/games/quiz-battle/QuizBattleCategoryWheel';
import { QuizBattleQuestionDeck } from '@/components/games/quiz-battle/QuizBattleQuestionDeck';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/components/ui/toast';
import { getEcho } from '@/lib/echo';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { isPlanGateError } from '@/lib/api-client';
import type {
    ChatGameSession,
    ChatMessage,
    QuizBattleFeedbackVote,
    QuizBattleGameAction,
} from '@/types/api';

type OptionEntry = { key: string; label: string };
type Overlay = 'none' | 'category' | 'question';

function shuffleOptions(options: Record<string, string> | unknown, seed: string): OptionEntry[] {
    const entries: OptionEntry[] = [];
    if (options && typeof options === 'object' && !Array.isArray(options)) {
        for (const [key, label] of Object.entries(options as Record<string, string>)) {
            entries.push({ key, label });
        }
    }
    let h = 0;
    for (let i = 0; i < seed.length; i++) h = (h * 31 + seed.charCodeAt(i)) >>> 0;
    const arr = [...entries];
    for (let i = arr.length - 1; i > 0; i--) {
        h = (h * 1664525 + 1013904223) >>> 0;
        const j = h % (i + 1);
        [arr[i], arr[j]] = [arr[j], arr[i]];
    }
    return arr;
}

function pipClass(ans?: { correct?: boolean } | null, current?: boolean) {
    if (!ans) return current ? 'qb-pip qb-pip--current' : 'qb-pip';
    return ans.correct ? 'qb-pip qb-pip--good' : 'qb-pip qb-pip--bad';
}

export function QuizBattleSessionPage() {
    const { gameSessionId } = useParams();
    const id = Number(gameSessionId);
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { member, refreshMember } = useAuth();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [pending, startTransition] = useTransition();
    const [chatOpen, setChatOpen] = useState(false);
    const [overlay, setOverlay] = useState<Overlay>('none');
    const [review, setReview] = useState<{
        roundIndex: number;
        questionIndex: number;
    } | null>(null);
    const [feedbackOpen, setFeedbackOpen] = useState(false);
    const [localHighlight, setLocalHighlight] = useState<{
        key: string;
        correct: boolean;
    } | null>(null);
    const [optimistic, setOptimistic] = useState<ChatGameSession | null>(null);
    const shuffleCache = useRef<Record<string, OptionEntry[]>>({});

    const { data: remote } = useQuery({
        queryKey: ['quiz-battle-session', id],
        queryFn: () => quizBattleApi.show(id),
        enabled: Number.isFinite(id),
        refetchInterval: 8000,
    });

    const game = optimistic ?? remote ?? null;
    const sessionId = game?.chat_session_id;

    const { data: messagesPage } = useQuery({
        queryKey: ['quiz-battle-chat', sessionId],
        queryFn: () => chatApi.listMessages(sessionId!, { perPage: 40 }),
        enabled: !!sessionId && chatOpen,
    });
    const messages = messagesPage?.data ?? [];

    useEffect(() => {
        if (!sessionId || !member?.id) return;
        const echo = getEcho();
        if (!echo) return;
        const channel = echo.private(`session.${sessionId}`);
        const handler = (gamePayload: ChatGameSession | null) => {
            if (gamePayload?.id === id) {
                setOptimistic(null);
                queryClient.setQueryData(['quiz-battle-session', id], gamePayload);
            }
        };
        channel.listen('.GameSessionUpdated', handler);
        return () => {
            channel.stopListening('.GameSessionUpdated');
            echo.leave(`session.${sessionId}`);
        };
    }, [sessionId, member?.id, id, queryClient]);

    const state = (game?.state ?? {}) as Record<string, unknown>;
    const rounds = (state.rounds as Record<string, unknown>[]) ?? [];
    const currentRoundIndex = Math.max(0, (game?.current_round ?? 1) - 1);
    const currentRound = rounds[currentRoundIndex] ?? {};
    const viewerId = member?.id;
    const player =
        viewerId != null
            ? ((currentRound.players as Record<string, Record<string, unknown>>)?.[String(viewerId)] ??
              {})
            : {};
    const qIndex = Number(player.current_question_index ?? 0);
    const questions = (currentRound.questions as Record<string, unknown>[]) ?? [];
    const question = questions[qIndex] as
        | { id: number; prompt_fa: string; options: Record<string, string>; correct_option_key: string }
        | undefined;
    const awaitingFeedback = Boolean(player.awaiting_feedback);
    const offered = (currentRound.offered_categories as { id: number; title_fa: string }[]) ?? [];
    const myFinished = Boolean(player.finished);
    const ended = Boolean(game && (game.status === 'ended' || game.phase === 'ended'));

    const myTurnPick =
        !ended && game?.phase === 'pick_category' && game.picker_user_id === viewerId;
    const myTurnAnswer =
        !ended &&
        game?.phase === 'answering' &&
        !myFinished &&
        Boolean(question) &&
        game.allowed_actions.includes('answer');

    const isMyTurn = myTurnPick || myTurnAnswer;

    useEffect(() => {
        if (awaitingFeedback) setFeedbackOpen(true);
    }, [awaitingFeedback, qIndex]);

    useEffect(() => {
        if (!myTurnPick && overlay === 'category') setOverlay('none');
        if (!myTurnAnswer && overlay === 'question') setOverlay('none');
    }, [myTurnPick, myTurnAnswer, overlay]);

    const optionList = useMemo(() => {
        if (!question || !game) return [];
        const seed = `${game.id}:${currentRoundIndex}:${qIndex}:${question.id}`;
        if (!shuffleCache.current[seed]) {
            shuffleCache.current[seed] = shuffleOptions(question.options, seed);
        }
        const removed = (player.removed_option_keys as string[] | undefined) ?? [];
        return shuffleCache.current[seed].filter((o) => !removed.includes(o.key));
    }, [question, game, currentRoundIndex, qIndex, player.removed_option_keys]);

    const runAction = (
        action: QuizBattleGameAction,
        payload: { category_id?: number; option_key?: string; vote?: QuizBattleFeedbackVote } = {},
        optimisticPatch?: (g: ChatGameSession) => ChatGameSession,
    ) => {
        if (!game || !sessionId) return;
        if (optimisticPatch) {
            setOptimistic(optimisticPatch(game));
        }
        startTransition(async () => {
            try {
                const next = await quizBattleApi.actionByGame(game.id, action, payload);
                setOptimistic(null);
                setLocalHighlight(null);
                queryClient.setQueryData(['quiz-battle-session', id], next);
                await refreshMember();
            } catch (err) {
                setOptimistic(null);
                setLocalHighlight(null);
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
            }
        });
    };

    const answer = (key: string) => {
        if (!question || !game) return;
        const correct = key === question.correct_option_key;
        setLocalHighlight({ key, correct });
        runAction('answer', { option_key: key });
    };

    const sendChat = async (body: string) => {
        if (!sessionId || !body.trim()) return;
        await chatApi.sendMessage(sessionId, body.trim(), {
            clientMessageId: crypto.randomUUID(),
        });
        void queryClient.invalidateQueries({ queryKey: ['quiz-battle-chat', sessionId] });
    };

    const openAction = () => {
        if (myTurnPick) setOverlay('category');
        else if (myTurnAnswer) setOverlay('question');
    };

    if (!game) {
        return (
            <div className="qb-shell flex min-h-screen items-center justify-center text-[var(--qb-muted)]">
                {t('common.loading')}
            </div>
        );
    }

    const partnerId =
        viewerId === game.member_one_id ? game.member_two_id : game.member_one_id;
    const myName =
        game.you?.display_name?.trim() ||
        member?.display_name?.trim() ||
        t('games.quizBattle.you');
    const myAvatar =
        game.you?.avatar_url ||
        (member?.avatar_path ? `/storage/${member.avatar_path}` : null);
    const oppName =
        game.opponent?.display_name?.trim() || t('games.quizBattle.opponent');
    const oppAvatar = game.opponent?.avatar_url ?? null;
    const totalRounds = game.total_rounds ?? 6;
    const ctaLabel = ended
        ? t('games.quizBattle.backToGames')
        : isMyTurn
          ? myTurnPick
              ? t('games.quizBattle.ctaPick')
              : t('games.quizBattle.ctaAnswer')
          : t('games.quizBattle.ctaWait');

    return (
        <div className="qb-shell qb-arena min-h-screen text-[var(--qb-ink)]">
            <div className="qb-arena__haze" aria-hidden />
            <header className="qb-header sticky top-0 z-20 flex items-center justify-between gap-3 px-4 py-3">
                <button
                    type="button"
                    className="qb-icon-btn"
                    onClick={() => navigate('/games')}
                >
                    ←
                </button>
                <div className="text-center">
                    <p className="qb-title">{t('games.quizBattle.title')}</p>
                    <p className="text-[11px] tracking-[0.18em] text-[var(--qb-muted)] uppercase">
                        {t('games.quizBattle.round', {
                            current: game.current_round ?? 1,
                            total: totalRounds,
                        })}
                    </p>
                </div>
                <button
                    type="button"
                    className="qb-icon-btn"
                    onClick={() => setChatOpen(true)}
                    aria-label={t('games.quizBattle.chat')}
                >
                    <MessageCircle className="h-5 w-5" />
                </button>
            </header>

            <section className="qb-duel mx-4 mt-3">
                <QuizBattleAvatar
                    name={myName}
                    avatarUrl={myAvatar}
                    score={game.your_total_score ?? 0}
                    side="me"
                    pulse={isMyTurn}
                />
                <div className="qb-duel__vs">
                    <span>VS</span>
                </div>
                <QuizBattleAvatar
                    name={oppName}
                    avatarUrl={oppAvatar}
                    score={game.opponent_total_score}
                    side="opponent"
                    pulse={!isMyTurn && !ended}
                />
            </section>

            <section className="qb-rounds mx-4 mt-5 space-y-2 pb-36">
                {Array.from({ length: totalRounds }).map((_, roundIdx) => {
                    const round = rounds[roundIdx] as Record<string, unknown> | undefined;
                    const players =
                        (round?.players as Record<
                            string,
                            { answers?: Record<string, { correct?: boolean }>; finished?: boolean }
                        >) ?? {};
                    const myAnswers = players[String(viewerId)]?.answers ?? {};
                    const oppAnswers = partnerId != null ? (players[String(partnerId)]?.answers ?? {}) : {};
                    const oppHidden = Boolean(
                        (players[String(partnerId ?? '')] as { hidden?: boolean } | undefined)?.hidden,
                    );
                    const isCurrent = roundIdx === currentRoundIndex && !ended;

                    return (
                        <div
                            key={roundIdx}
                            className={`qb-round-row ${isCurrent ? 'qb-round-row--live' : ''}`}
                        >
                            <div className="qb-round-row__side qb-round-row__side--me">
                                {[0, 1, 2].map((qi) => {
                                    const ans = myAnswers[String(qi)];
                                    return (
                                        <button
                                            key={qi}
                                            type="button"
                                            className={pipClass(
                                                ans,
                                                isCurrent && qi === qIndex && !myFinished,
                                            )}
                                            disabled={!ans}
                                            onClick={() =>
                                                setReview({ roundIndex: roundIdx, questionIndex: qi })
                                            }
                                            aria-label={`R${roundIdx + 1} Q${qi + 1}`}
                                        />
                                    );
                                })}
                            </div>
                            <div className="qb-round-row__badge">
                                <span>{roundIdx + 1}</span>
                            </div>
                            <div className="qb-round-row__side qb-round-row__side--opp">
                                {[0, 1, 2].map((qi) => {
                                    const ans = oppHidden ? undefined : oppAnswers[String(qi)];
                                    return (
                                        <button
                                            key={qi}
                                            type="button"
                                            className={pipClass(ans)}
                                            disabled={!ans}
                                            onClick={() =>
                                                ans
                                                    ? setReview({
                                                          roundIndex: roundIdx,
                                                          questionIndex: qi,
                                                      })
                                                    : undefined
                                            }
                                            aria-label={`R${roundIdx + 1} opp Q${qi + 1}`}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    );
                })}
            </section>

            {ended ? (
                <div className="fixed inset-x-0 bottom-0 z-30 px-4 pb-[max(1rem,env(safe-area-inset-bottom))] pt-2">
                    <EndBanner
                        outcome={game.outcome_for_viewer}
                        stopsChat={Boolean(game.stops_chat_on_end)}
                        onBack={() => navigate('/games')}
                        t={t}
                    />
                </div>
            ) : (
                <div className="qb-cta-bar">
                    <button
                        type="button"
                        className={`qb-cta ${isMyTurn ? 'qb-cta--go' : 'qb-cta--wait'}`}
                        disabled={!isMyTurn || pending}
                        onClick={openAction}
                    >
                        <span>{ctaLabel}</span>
                    </button>
                </div>
            )}

            {overlay === 'category' && myTurnPick ? (
                <div className="qb-overlay">
                    <button
                        type="button"
                        className="qb-overlay__close"
                        onClick={() => setOverlay('none')}
                    >
                        <X className="h-5 w-5" />
                    </button>
                    <QuizBattleCategoryWheel
                        categories={offered}
                        hint={t('games.quizBattle.pickCategory')}
                        rerollLabel={t('games.quizBattle.reroll')}
                        canReroll={game.allowed_actions.includes('reroll_categories')}
                        pending={pending}
                        onPick={(categoryId) => {
                            setOverlay('none');
                            runAction('pick_category', { category_id: categoryId });
                        }}
                        onReroll={() => runAction('reroll_categories')}
                    />
                </div>
            ) : null}

            {overlay === 'question' && myTurnAnswer ? (
                <div className="qb-overlay qb-overlay--question">
                    <button
                        type="button"
                        className="qb-overlay__close"
                        onClick={() => setOverlay('none')}
                    >
                        <X className="h-5 w-5" />
                    </button>
                    <QuizBattleQuestionDeck
                        sealedLabel={t('games.quizBattle.sealedCard')}
                        categoryTitle={
                            (currentRound.category as { title_fa?: string } | undefined)?.title_fa
                        }
                        prompt={question?.prompt_fa}
                        options={optionList}
                        pending={pending}
                        awaitingFeedback={awaitingFeedback}
                        highlight={localHighlight}
                        revealedKey={player.revealed_option_key as string | undefined}
                        canReveal={game.allowed_actions.includes('reveal_answer')}
                        canRemoveTwo={game.allowed_actions.includes('remove_two')}
                        revealLabel={t('games.quizBattle.reveal')}
                        removeTwoLabel={t('games.quizBattle.removeTwo')}
                        revealedHint={
                            player.revealed_option_key
                                ? t('games.quizBattle.revealedHint', {
                                      key: String(player.revealed_option_key).toUpperCase(),
                                  })
                                : undefined
                        }
                        onOpen={() => undefined}
                        onAnswer={answer}
                        onReveal={() => runAction('reveal_answer')}
                        onRemoveTwo={() => runAction('remove_two')}
                    />
                </div>
            ) : null}

            {feedbackOpen && awaitingFeedback ? (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/55 p-4 sm:items-center">
                    <div className="qb-modal w-full max-w-md space-y-3 rounded-3xl p-5">
                        <h3 className="qb-title text-xl">{t('games.quizBattle.feedbackTitle')}</h3>
                        {(
                            [
                                ['cool', t('games.quizBattle.feedbackCool')],
                                ['disliked', t('games.quizBattle.feedbackDisliked')],
                                ['wrong_answer', t('games.quizBattle.feedbackWrong')],
                            ] as const
                        ).map(([vote, label]) => (
                            <button
                                key={vote}
                                type="button"
                                className="qb-deck__option"
                                onClick={() => {
                                    setFeedbackOpen(false);
                                    runAction('feedback', { vote });
                                }}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
            ) : null}

            {review ? (
                <ReviewSheet
                    game={game}
                    viewerId={viewerId!}
                    partnerId={partnerId!}
                    myName={myName}
                    oppName={oppName}
                    roundIndex={review.roundIndex}
                    questionIndex={review.questionIndex}
                    onClose={() => setReview(null)}
                    t={t}
                />
            ) : null}

            {chatOpen && sessionId ? (
                <ChatDrawer
                    messages={messages}
                    onClose={() => setChatOpen(false)}
                    onSend={(body) => void sendChat(body)}
                    t={t}
                />
            ) : null}
        </div>
    );
}

function EndBanner({
    outcome,
    stopsChat,
    onBack,
    t,
}: {
    outcome?: string | null;
    stopsChat: boolean;
    onBack: () => void;
    t: (k: string, o?: Record<string, unknown>) => string;
}) {
    const title =
        outcome === 'win'
            ? t('games.quizBattle.youWon')
            : outcome === 'lose'
              ? t('games.quizBattle.youLost')
              : t('games.quizBattle.draw');
    return (
        <div className="qb-end space-y-3 rounded-3xl p-5 text-center">
            <h2 className="qb-end__title qb-title text-3xl">{title}</h2>
            {stopsChat ? <p className="text-sm text-[var(--qb-muted)]">{t('games.quizBattle.endCta')}</p> : null}
            <button type="button" className="qb-cta qb-cta--go w-full" onClick={onBack}>
                {t('games.quizBattle.backToGames')}
            </button>
        </div>
    );
}

function ReviewSheet({
    game,
    viewerId,
    partnerId,
    myName,
    oppName,
    roundIndex,
    questionIndex,
    onClose,
    t,
}: {
    game: ChatGameSession;
    viewerId: number;
    partnerId: number;
    myName: string;
    oppName: string;
    roundIndex: number;
    questionIndex: number;
    onClose: () => void;
    t: (k: string) => string;
}) {
    const rounds = ((game.state as Record<string, unknown>).rounds as Record<string, unknown>[]) ?? [];
    const round = rounds[roundIndex] ?? {};
    const question = ((round.questions as Record<string, unknown>[]) ?? [])[questionIndex] as
        | { prompt_fa: string; options: Record<string, string>; correct_option_key: string }
        | undefined;
    const players = (round.players as Record<string, Record<string, unknown>>) ?? {};
    const mine = (players[String(viewerId)]?.answers as Record<string, { option_key?: string; correct?: boolean }>)?.[
        String(questionIndex)
    ];
    const theirsHidden = Boolean(players[String(partnerId)]?.hidden);
    const theirs = theirsHidden
        ? null
        : (players[String(partnerId)]?.answers as Record<string, { option_key?: string; correct?: boolean }>)?.[
              String(questionIndex)
          ];

    return (
        <div className="fixed inset-0 z-40 flex items-end justify-center bg-black/55 p-4 sm:items-center">
            <div className="qb-modal max-h-[85vh] w-full max-w-md overflow-y-auto rounded-3xl p-5">
                <div className="mb-3 flex items-center justify-between">
                    <h3 className="qb-title text-xl">{t('games.quizBattle.reviewTitle')}</h3>
                    <button type="button" onClick={onClose}>
                        <X className="h-5 w-5" />
                    </button>
                </div>
                <p className="mb-4 text-base">{question?.prompt_fa}</p>
                <div className="space-y-2">
                    {question
                        ? Object.entries(question.options).map(([key, label]) => (
                              <div
                                  key={key}
                                  className={`rounded-xl px-3 py-2 text-sm ${
                                      key === question.correct_option_key
                                          ? 'bg-[var(--qb-good)]/20'
                                          : 'bg-white/5'
                                  }`}
                              >
                                  <strong className="me-2">{key.toUpperCase()}.</strong>
                                  {label}
                                  {mine?.option_key === key ? (
                                      <span className="ms-2 text-[var(--qb-accent)]">({myName})</span>
                                  ) : null}
                                  {theirs?.option_key === key ? (
                                      <span className="ms-2 text-[var(--qb-cyan)]">({oppName})</span>
                                  ) : null}
                              </div>
                          ))
                        : null}
                </div>
                {theirsHidden ? (
                    <p className="mt-3 text-xs text-[var(--qb-muted)]">{t('games.quizBattle.opponentHidden')}</p>
                ) : null}
            </div>
        </div>
    );
}

function ChatDrawer({
    messages,
    onClose,
    onSend,
    t,
}: {
    messages: ChatMessage[];
    onClose: () => void;
    onSend: (body: string) => void;
    t: (k: string) => string;
}) {
    const [body, setBody] = useState('');
    return (
        <div className="fixed inset-0 z-40 flex justify-end bg-black/40">
            <div className="qb-chat flex h-full w-full max-w-md flex-col">
                <div className="flex items-center justify-between border-b border-white/10 px-4 py-3">
                    <h3 className="qb-title">{t('games.quizBattle.chat')}</h3>
                    <button type="button" onClick={onClose}>
                        <X className="h-5 w-5" />
                    </button>
                </div>
                <div className="flex-1 space-y-2 overflow-y-auto px-3 py-3">
                    {messages.map((m) => (
                        <div
                            key={m.id ?? m.client_message_id}
                            className={`max-w-[85%] rounded-2xl px-3 py-2 text-sm ${
                                m.sender_id == null
                                    ? 'mx-auto bg-white/5 text-center text-[var(--qb-muted)]'
                                    : 'bg-[var(--qb-accent)]/20'
                            }`}
                        >
                            {m.body}
                        </div>
                    ))}
                </div>
                <form
                    className="flex gap-2 border-t border-white/10 p-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        onSend(body);
                        setBody('');
                    }}
                >
                    <input
                        className="flex-1 rounded-full bg-white/10 px-4 py-2 text-sm outline-none"
                        value={body}
                        onChange={(e) => setBody(e.target.value)}
                        placeholder={t('games.quizBattle.chatPlaceholder')}
                    />
                    <Button type="submit" size="sm">
                        {t('common.send')}
                    </Button>
                </form>
            </div>
        </div>
    );
}
