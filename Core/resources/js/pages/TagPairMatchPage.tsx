import { useCallback, useEffect, useRef, useState } from 'react';
import { Heart, Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { likesApi } from '@/api/likes';
import { tagPairMatchApi, type TagPairMatchCandidate } from '@/api/tag-pair-match';
import { DirectMessageComposeSheet } from '@/components/direct-chat/DirectMessageComposeSheet';
import { AlreadyChattingDialog } from '@/components/likes/AlreadyChattingDialog';
import { TopBar } from '@/components/layout/TopBar';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { useTypewriterText } from '@/hooks/useTypewriterText';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

type Phase = 'idle' | 'searching' | 'success';

function defaultAvatarForGender(gender?: string | null): string {
    const g = (gender ?? '').trim().toLowerCase();
    if (g === 'male' || g === 'مرد' || g === 'm') {
        return '/images/defualt-boy-profile.png';
    }
    if (g === 'female' || g === 'زن' || g === 'f') {
        return '/images/defualt-girl-profile.png';
    }
    return '/images/default-profile.svg';
}

function resolvePhoto(c: TagPairMatchCandidate | null | undefined): string {
    return c?.photo_url || c?.avatar_url || defaultAvatarForGender(c?.gender);
}

export function TagPairMatchPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const { member, refreshMember } = useAuth();
    const queryClient = useQueryClient();

    const [phase, setPhase] = useState<Phase>('idle');
    const [displayPartner, setDisplayPartner] = useState<TagPairMatchCandidate | null>(null);
    const [matched, setMatched] = useState<TagPairMatchCandidate | null>(null);
    const [chatOpen, setChatOpen] = useState(false);
    const [finding, setFinding] = useState(false);
    const [likeLoading, setLikeLoading] = useState(false);
    const [likedLocally, setLikedLocally] = useState(false);
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);
    const [alreadyChattingOpen, setAlreadyChattingOpen] = useState(false);
    const [alreadyChattingSessionId, setAlreadyChattingSessionId] = useState<number | null>(null);
    const [dealKey, setDealKey] = useState(0);
    const [compatibilityText, setCompatibilityText] = useState<string | null>(null);
    const [compatibilityLoading, setCompatibilityLoading] = useState(false);
    const animRef = useRef<number | null>(null);
    const compatibilityRequestRef = useRef(0);

    const { data: meta, refetch: refetchMeta } = useQuery({
        queryKey: ['tag-pair-match-meta'],
        queryFn: tagPairMatchApi.meta,
        staleTime: 30_000,
    });

    const myPhoto = member?.avatar_path
        ? `/storage/${member.avatar_path}`
        : defaultAvatarForGender(member?.gender);

    const { displayed: typedCompatibility, isTyping: isTypingCompatibility } = useTypewriterText(
        compatibilityText,
        phase === 'success' && Boolean(compatibilityText),
    );

    const stopAnim = useCallback(() => {
        if (animRef.current !== null) {
            window.clearTimeout(animRef.current);
            animRef.current = null;
        }
    }, []);

    const resetCompatibility = useCallback(() => {
        compatibilityRequestRef.current += 1;
        setCompatibilityText(null);
        setCompatibilityLoading(false);
    }, []);

    const prefetchCompatibility = useCallback((runId: number) => {
        const requestId = ++compatibilityRequestRef.current;
        setCompatibilityText(null);
        setCompatibilityLoading(true);
        void tagPairMatchApi
            .compatibility(runId)
            .then((result) => {
                if (compatibilityRequestRef.current !== requestId) return;
                const text = result.text?.trim() ?? '';
                setCompatibilityText(text !== '' ? text : null);
            })
            .catch(() => {
                if (compatibilityRequestRef.current !== requestId) return;
                setCompatibilityText(null);
            })
            .finally(() => {
                if (compatibilityRequestRef.current !== requestId) return;
                setCompatibilityLoading(false);
            });
    }, []);

    useEffect(() => () => stopAnim(), [stopAnim]);

    const runReelAnimation = useCallback(
        (reel: TagPairMatchCandidate[], winner: TagPairMatchCandidate) => {
            stopAnim();
            setPhase('searching');
            setMatched(null);
            setLikedLocally(false);

            // Winner is always last in the API reel — shuffle only the decoys so
            // every card is shown and the real match only lands at the end.
            const frames = (reel.length > 0 ? reel : []).filter(
                (c) => c.user_id !== winner.user_id,
            );

            const revealWinner = () => {
                setDisplayPartner(winner);
                setDealKey((k) => k + 1);
                setMatched(winner);
                setPhase('success');
                animRef.current = null;
            };

            if (frames.length === 0) {
                setDisplayPartner(winner);
                setDealKey((k) => k + 1);
                animRef.current = window.setTimeout(revealWinner, 420);
                return;
            }

            let idx = 0;
            const showNext = () => {
                const frame = frames[idx];
                if (!frame) {
                    revealWinner();
                    return;
                }

                setDisplayPartner(frame);
                setDealKey((k) => k + 1);
                idx += 1;

                if (idx >= frames.length) {
                    // Brief pause on the last decoy, then land on the real match.
                    animRef.current = window.setTimeout(revealWinner, 280);
                    return;
                }

                // Sequential dwell: fast start, slower toward the end — every card shown.
                const t = idx / frames.length;
                const delay = 55 + t * t * 150;
                animRef.current = window.setTimeout(showNext, delay);
            };

            showNext();
        },
        [stopAnim],
    );

    const handleFind = async () => {
        if (finding) return;
        setFinding(true);
        resetCompatibility();
        try {
            const result = await tagPairMatchApi.find();
            await refreshMember();
            void refetchMeta();
            prefetchCompatibility(result.run_id);
            runReelAnimation(result.reel, result.match);
        } catch (err) {
            setPhase('idle');
            setDisplayPartner(null);
            resetCompatibility();
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setFinding(false);
        }
    };

    const handleKeepSwiping = () => {
        stopAnim();
        setPhase('idle');
        setDisplayPartner(null);
        setMatched(null);
        setChatOpen(false);
        setLikedLocally(false);
        resetCompatibility();
    };

    const handleLike = async () => {
        if (!matched || likedLocally || likeLoading) return;
        setLikeLoading(true);
        try {
            const result = await likesApi.send(matched.user_id);
            const alreadyChatting = Boolean(result.already_chatting && result.chat_session_id);
            setLikedLocally(true);
            toast({
                title: result.matched
                    ? alreadyChatting
                        ? t('likes.alreadyChattingToast')
                        : t('likes.matched')
                    : t('likes.sent'),
            });
            await refreshMember();
            void queryClient.invalidateQueries({ queryKey: ['likes-meta'] });
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });

            if (alreadyChatting) {
                setAlreadyChattingSessionId(result.chat_session_id);
                setAlreadyChattingOpen(true);
                return;
            }

            if (result.matched && result.chat_session_id) {
                navigate(`/chat/${result.chat_session_id}`);
            }
        } catch (err) {
            const code =
                err && typeof err === 'object' && 'code' in err
                    ? String((err as { code?: string }).code ?? '')
                    : '';
            if (code === 'like.already_liked') {
                setLikedLocally(true);
                return;
            }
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
            setLikeLoading(false);
        }
    };

    const remaining = meta?.remaining ?? null;
    const partnerPhoto = displayPartner ? resolvePhoto(displayPartner) : null;
    const isShuffling = phase === 'searching';
    const isMatched = phase === 'success';
    const showCompatibility =
        isMatched && (compatibilityLoading || Boolean(compatibilityText));

    return (
        <PageTransition>
            <style>{`
                @keyframes tpm-hand-shuffle {
                    0%, 100% { transform: rotate(8deg) translateY(0); }
                    20% { transform: rotate(14deg) translateY(-10px); }
                    45% { transform: rotate(3deg) translateY(3px); }
                    70% { transform: rotate(12deg) translateY(-7px); }
                }
                @keyframes tpm-me-hold {
                    0%, 100% { transform: rotate(-8deg) translateX(12px) translateY(0); }
                    50% { transform: rotate(-11deg) translateX(8px) translateY(-4px); }
                }
                @keyframes tpm-deal-flip {
                    0% { opacity: 0.35; transform: translateY(-34%) rotate(22deg) scale(1.1); }
                    55% { opacity: 1; transform: translateY(8%) rotate(-5deg) scale(0.96); }
                    100% { opacity: 1; transform: translateY(0) rotate(0) scale(1); }
                }
                @keyframes tpm-deal-land {
                    0% { transform: translateY(-12%) scale(1.06); }
                    60% { transform: translateY(4%) scale(0.97); }
                    100% { transform: translateY(0) scale(1); }
                }
                @keyframes tpm-heartbeat {
                    0%, 100% { transform: scale(1); }
                    12% { transform: scale(1.28); }
                    24% { transform: scale(1); }
                    36% { transform: scale(1.18); }
                    48% { transform: scale(1); }
                }
                @keyframes tpm-heart-soft {
                    0%, 100% { transform: scale(1); opacity: 1; }
                    50% { transform: scale(1.06); opacity: 0.92; }
                }
                @keyframes tpm-why-blink {
                    0%, 45% { opacity: 1; }
                    50%, 100% { opacity: 0; }
                }
            `}</style>
            <div className="flex min-h-[100dvh] flex-col bg-black text-white">
                <TopBar title={t('tagPairMatch.title')} />

                <PageScroll className="flex flex-1 flex-col items-center justify-between px-6 pb-10 pt-8">
                    <div className="relative mt-4 flex w-full max-w-sm items-center justify-center">
                        <div
                            className="relative z-10 h-44 w-36 overflow-hidden rounded-[1.5rem] border border-white/10 bg-zinc-900 shadow-2xl sm:h-52 sm:w-40"
                            style={{
                                transform: 'rotate(-8deg) translateX(12px)',
                                transformOrigin: '70% 90%',
                                animation: isShuffling ? 'tpm-me-hold 0.42s ease-in-out infinite' : undefined,
                            }}
                        >
                            <img src={myPhoto} alt="" className="h-full w-full object-cover" />
                        </div>

                        <div
                            className="relative z-20 h-44 w-36 sm:h-52 sm:w-40"
                            style={{
                                transform: 'rotate(8deg) translateX(-12px)',
                                transformOrigin: '30% 90%',
                                animation: isShuffling ? 'tpm-hand-shuffle 0.34s ease-in-out infinite' : undefined,
                            }}
                        >
                            {isShuffling ? (
                                <>
                                    <div
                                        aria-hidden="true"
                                        className="absolute inset-0 rounded-[1.5rem] border border-white/10 bg-zinc-800 opacity-55 shadow-xl"
                                        style={{ transform: 'translate(10px, -8px) rotate(7deg)' }}
                                    />
                                    <div
                                        aria-hidden="true"
                                        className="absolute inset-0 rounded-[1.5rem] border border-white/10 bg-zinc-700 opacity-85 shadow-xl"
                                        style={{ transform: 'translate(5px, -4px) rotate(3deg)' }}
                                    />
                                </>
                            ) : null}
                            <div className="relative z-10 h-full w-full overflow-hidden rounded-[1.5rem] border border-white/10 bg-zinc-900 shadow-2xl">
                                {phase === 'idle' ? (
                                    <div className="flex h-full w-full items-center justify-center bg-zinc-800 text-5xl font-light text-white/50">
                                        {t('tagPairMatch.questionMark')}
                                    </div>
                                ) : (
                                    <img
                                        key={`${displayPartner?.user_id ?? 'spin'}-${dealKey}`}
                                        src={partnerPhoto || defaultAvatarForGender()}
                                        alt=""
                                        className="h-full w-full object-cover"
                                        style={{
                                            transformOrigin: '50% 85%',
                                            animation: isShuffling
                                                ? 'tpm-deal-flip 0.28s cubic-bezier(0.22, 1.1, 0.36, 1) both'
                                                : isMatched
                                                  ? 'tpm-deal-land 0.45s cubic-bezier(0.22, 1.15, 0.36, 1) both'
                                                  : undefined,
                                        }}
                                    />
                                )}
                            </div>
                        </div>

                        <div className="absolute left-1/2 top-1/2 z-30 -translate-x-1/2 -translate-y-1/2">
                            <div
                                className="flex h-12 w-12 items-center justify-center rounded-full bg-[#FF007F] shadow-lg shadow-[#FF007F]/40"
                                style={{
                                    animation: isMatched
                                        ? 'tpm-heartbeat 0.9s ease-in-out infinite'
                                        : isShuffling
                                          ? 'tpm-heart-soft 1.1s ease-in-out infinite'
                                          : undefined,
                                }}
                            >
                                <Heart className="h-6 w-6 fill-white text-white" />
                            </div>
                        </div>
                    </div>

                    <div className="mt-10 flex w-full max-w-sm flex-col items-center text-center">
                        {phase === 'success' ? (
                            <>
                                <h1
                                    className="text-5xl font-bold lowercase tracking-tight text-white"
                                    style={{ fontFamily: '"Playfair Display", Georgia, serif' }}
                                >
                                    {t('tagPairMatch.matchTitle')}
                                </h1>
                                {showCompatibility ? (
                                    <div
                                        className="mt-4 w-full rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-right"
                                        dir="auto"
                                        aria-live="polite"
                                    >
                                        <span className="block text-[0.7rem] font-semibold text-white/55">
                                            {t('tagPairMatch.whyLabel')}
                                        </span>
                                        {compatibilityText ? (
                                            <p className="mt-1.5 text-sm leading-relaxed text-white/90 whitespace-pre-wrap">
                                                {typedCompatibility}
                                                {isTypingCompatibility ? (
                                                    <span
                                                        aria-hidden="true"
                                                        className="ms-0.5 inline-block h-[1em] w-[0.45em] align-[-0.1em] bg-white/75"
                                                        style={{ animation: 'tpm-why-blink 0.9s steps(1) infinite' }}
                                                    />
                                                ) : null}
                                            </p>
                                        ) : (
                                            <p className="mt-1.5 text-sm leading-relaxed text-white/55">
                                                {t('tagPairMatch.whyWriting')}
                                                <span
                                                    aria-hidden="true"
                                                    className="ms-0.5 inline-block h-[1em] w-[0.45em] align-[-0.1em] bg-white/75"
                                                    style={{ animation: 'tpm-why-blink 0.9s steps(1) infinite' }}
                                                />
                                            </p>
                                        )}
                                    </div>
                                ) : null}
                                <p className="mt-3 max-w-xs text-sm text-white/70">
                                    {t('tagPairMatch.matchSubtitle')}
                                </p>
                            </>
                        ) : (
                            <>
                                <h1
                                    className="text-4xl font-bold lowercase text-white/90"
                                    style={{ fontFamily: '"Playfair Display", Georgia, serif' }}
                                >
                                    {t('tagPairMatch.matchTitle')}
                                </h1>
                                <p className="mt-3 text-sm text-white/60">
                                    {phase === 'searching'
                                        ? t('tagPairMatch.searching')
                                        : remaining !== null
                                          ? t('tagPairMatch.remaining', { count: remaining })
                                          : null}
                                </p>
                                <p className="mt-3 max-w-xs text-xs leading-relaxed text-white/50">
                                    {t('tagPairMatch.idleHint')}
                                </p>
                            </>
                        )}
                    </div>

                    <div className="mt-auto flex w-full max-w-sm flex-col items-center gap-4 pt-10">
                        {phase === 'success' ? (
                            <>
                                <button
                                    type="button"
                                    onClick={handleKeepSwiping}
                                    className="text-sm font-semibold uppercase tracking-wide text-white underline underline-offset-4"
                                >
                                    {t('tagPairMatch.keepSwiping')}
                                </button>
                                <div className="grid w-full grid-cols-[minmax(0,1fr)_minmax(0,9fr)] items-stretch gap-2">
                                    <button
                                        type="button"
                                        aria-label={likedLocally ? t('likes.alreadyLiked') : t('likes.like')}
                                        disabled={likeLoading || likedLocally}
                                        onClick={() => void handleLike()}
                                        className={cn(
                                            'inline-flex aspect-square w-full items-center justify-center rounded-full text-white transition disabled:opacity-70',
                                            likedLocally
                                                ? 'bg-[#e11d48]/25 text-[#ff8fa3]'
                                                : 'bg-gradient-to-br from-[#ff4d6d] to-[#e11d48]',
                                        )}
                                    >
                                        {likeLoading ? (
                                            <Loader2 className="h-5 w-5 animate-spin" />
                                        ) : (
                                            <Heart
                                                className={cn(
                                                    'h-5 w-5',
                                                    likedLocally ? 'fill-current' : 'fill-white',
                                                )}
                                            />
                                        )}
                                    </button>
                                    <Button
                                        type="button"
                                        className="h-full min-h-0 w-full rounded-full bg-[#FF5722] text-sm font-bold uppercase tracking-wide text-white hover:bg-[#FF5722]/90"
                                        onClick={() => setChatOpen(true)}
                                    >
                                        {t('tagPairMatch.chatNow')}
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <Button
                                type="button"
                                disabled={finding || phase === 'searching'}
                                className="h-14 w-full rounded-full bg-[#FF5722] text-base font-bold uppercase tracking-wide text-white hover:bg-[#FF5722]/90 disabled:opacity-60"
                                onClick={() => void handleFind()}
                            >
                                {finding || phase === 'searching' ? (
                                    <Loader2 className="h-5 w-5 animate-spin" />
                                ) : (
                                    t('tagPairMatch.findMatch')
                                )}
                            </Button>
                        )}
                    </div>
                </PageScroll>
            </div>

            <DirectMessageComposeSheet
                userId={matched?.user_id ?? null}
                open={chatOpen}
                onOpenChange={setChatOpen}
                targetVerified={matched?.is_verified ?? false}
            />

            <AlreadyChattingDialog
                open={alreadyChattingOpen}
                onOpenChange={(open) => {
                    setAlreadyChattingOpen(open);
                    if (!open) {
                        void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
                    }
                }}
                userId={matched?.user_id ?? 0}
                chatSessionId={alreadyChattingSessionId}
            />

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </PageTransition>
    );
}
