import { useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import {
    ChevronLeft,
    ChevronRight,
    CircleStop,
    MessageCircle,
    MousePointerClick,
    Palette,
    Share2,
    Shield,
    ShieldBan,
    Sparkles,
    Hand,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { markChatTourSeen } from '@/lib/chat-wallpaper';
import { CHAT_REACTION_EMOJIS } from '@/lib/chat-reactions';
import { CHAT_MESSAGE_HOLD_MS } from '@/lib/chat-message-press';
import { ChatSwipeReplyHint } from '@/components/chat/ChatSwipeReplyHint';
import { cn } from '@/lib/utils';

interface ChatOnboardingTourProps {
    open: boolean;
    onClose: () => void;
}

const STEP_COUNT = 7;

const TITLE_KEYS = [
    'chat.tour.welcomeTitle',
    'chat.tour.endChatTitle',
    'chat.tour.reactionsTitle',
    'chat.tour.replyTitle',
    'chat.tour.safetyTitle',
    'chat.tour.shareProfileTitle',
    'chat.tour.wallpaperTitle',
] as const;

const DESC_KEYS = [
    'chat.tour.welcomeDesc',
    'chat.tour.endChatDesc',
    'chat.tour.safetyDesc',
    'chat.tour.shareProfileDesc',
    'chat.tour.wallpaperDesc',
] as const;

function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState(
        () => typeof window !== 'undefined' && window.matchMedia(query).matches,
    );

    useEffect(() => {
        const mq = window.matchMedia(query);
        const update = () => setMatches(mq.matches);
        update();
        mq.addEventListener('change', update);
        return () => mq.removeEventListener('change', update);
    }, [query]);

    return matches;
}

function useDemoLoop(phases: { key: string; ms: number }[], enabled: boolean) {
    const [phase, setPhase] = useState(phases[0]?.key ?? 'idle');

    useEffect(() => {
        if (!enabled || phases.length === 0) {
            return;
        }

        let index = 0;
        let timer: ReturnType<typeof setTimeout>;

        const tick = () => {
            setPhase(phases[index].key);
            timer = setTimeout(() => {
                index = (index + 1) % phases.length;
                tick();
            }, phases[index].ms);
        };

        tick();

        return () => clearTimeout(timer);
    }, [enabled, phases]);

    return phase;
}

function TourMockComposer({ highlightEnd }: { highlightEnd?: boolean }) {
    return (
        <div className="flex items-end gap-2">
            <div className="chat-glass-surface h-10 min-w-0 flex-1 rounded-[20px] px-3" />
            <div className="relative">
                {highlightEnd && (
                    <>
                        <span className="pointer-events-none absolute -inset-2 animate-ping rounded-full bg-red-500/35" />
                        <span className="pointer-events-none absolute -inset-1 rounded-full ring-2 ring-red-500 ring-offset-2 ring-offset-card/80" />
                    </>
                )}
                <div
                    className={cn(
                        'relative flex h-10 w-10 items-center justify-center rounded-full text-red-600 ring-1 ring-white/25 transition-transform duration-500',
                        highlightEnd && 'scale-110 bg-red-500/15 shadow-lg shadow-red-500/25',
                    )}
                >
                    <CircleStop className="h-4 w-4" />
                </div>
            </div>
            <div className="flex h-10 w-10 items-center justify-center rounded-full bg-brand/80 text-white opacity-60">
                <div className="h-4 w-4 rounded-sm bg-white/80" />
            </div>
        </div>
    );
}

function TourEndChatIllustration() {
    return (
        <div className="rounded-xl bg-gradient-to-b from-muted/30 to-card/50 p-4 ring-1 ring-border/50">
            <TourMockComposer highlightEnd />
        </div>
    );
}

function TourMockPartnerBubble({
    body,
    holding,
    className,
    style,
}: {
    body: string;
    holding?: boolean;
    className?: string;
    style?: React.CSSProperties;
}) {
    return (
        <div
            className={cn('chat-message-interactive max-w-[min(82%,240px)]', className)}
            style={style}
        >
            <div
                data-message-bubble
                className={cn(
                    'chat-message-hold-partner relative rounded-2xl rounded-bs-md bg-card px-3 py-2 text-[15px] leading-[1.35] text-foreground shadow-sm ring-1 ring-border',
                    holding && 'chat-message-hold-active',
                )}
            >
                <p className="pointer-events-none select-none whitespace-pre-wrap pe-10">{body}</p>
                <span className="pointer-events-none absolute bottom-1.5 end-2.5 text-[11px] text-muted-foreground">
                    12:34
                </span>
            </div>
        </div>
    );
}

function TourMockReactionMenu({
    visible,
    highlightEmoji,
}: {
    visible: boolean;
    highlightEmoji?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto flex w-full max-w-[280px] flex-col gap-2 transition-all duration-220',
                visible ? 'chat-action-menu-in opacity-100' : 'pointer-events-none opacity-0 scale-90',
            )}
        >
            <div className="flex items-center justify-between gap-0.5 rounded-2xl border border-white/10 bg-[oklch(22%_0.02_264/0.92)] px-1.5 py-1.5 shadow-2xl backdrop-blur-xl">
                {CHAT_REACTION_EMOJIS.slice(0, 6).map((emoji, index) => (
                    <div
                        key={emoji}
                        className={cn(
                            'chat-action-emoji-btn flex h-9 w-9 items-center justify-center rounded-xl text-[1.4rem] leading-none',
                            visible && 'opacity-100',
                            highlightEmoji === emoji && 'bg-white/15 ring-2 ring-brand scale-110',
                        )}
                        style={visible ? { animationDelay: `${index * 35}ms` } : undefined}
                    >
                        {emoji}
                    </div>
                ))}
            </div>
        </div>
    );
}

function TourReactionIllustration({
    sampleMessage,
    holdHint,
}: {
    sampleMessage: string;
    holdHint: string;
}) {
    const phases = useMemo(
        () => [
            { key: 'idle', ms: 700 },
            { key: 'press', ms: CHAT_MESSAGE_HOLD_MS + 120 },
            { key: 'menu', ms: 1100 },
            { key: 'pick', ms: 650 },
            { key: 'done', ms: 1600 },
        ],
        [],
    );

    const phase = useDemoLoop(phases, true);
    const menuOpen = phase === 'menu' || phase === 'pick';
    const holding = phase === 'press';
    const picked = phase === 'pick' || phase === 'done';
    const showBurst = phase === 'done';

    return (
        <div className="relative h-[13.5rem] overflow-hidden rounded-xl bg-gradient-to-b from-muted/25 to-card/60 p-3 ring-1 ring-border/50">
            <div className="flex justify-start px-1 pt-2">
                <TourMockPartnerBubble body={sampleMessage} holding={holding} />
            </div>

            {phase === 'press' && (
                <div className="pointer-events-none absolute start-16 top-14 z-20 flex flex-col items-center gap-1 animate-pulse">
                    <Hand className="h-5 w-5 text-brand" />
                    <span className="rounded-full bg-brand/15 px-2 py-0.5 text-[10px] font-semibold text-brand">
                        {holdHint}
                    </span>
                </div>
            )}

            <div className="absolute inset-x-2 top-[4.5rem]">
                <TourMockReactionMenu visible={menuOpen} highlightEmoji={picked ? '👍' : undefined} />
            </div>

            {showBurst && (
                <span
                    aria-hidden
                    className="chat-reaction-burst-main pointer-events-none absolute start-12 top-10 z-30 text-3xl select-none"
                >
                    👍
                </span>
            )}

            {(phase === 'done' || picked) && (
                <div className="absolute start-3 bottom-3">
                    <span
                        className={cn(
                            'inline-flex items-center gap-0.5 rounded-full border border-brand/40 bg-brand/10 px-2 py-0.5 text-xs text-brand shadow-sm',
                            showBurst && 'chat-reaction-pill-pop',
                        )}
                    >
                        <span className="text-sm leading-none">👍</span>
                    </span>
                </div>
            )}
        </div>
    );
}

function TourReplyIllustration({
    sampleMessage,
    partnerLabel,
    previewText,
}: {
    sampleMessage: string;
    partnerLabel: string;
    previewText: string;
}) {
    const isCoarse = useMediaQuery('(pointer: coarse)');
    const [swipeOffset, setSwipeOffset] = useState(0);
    const phases = useMemo(
        () =>
            isCoarse
                ? [
                      { key: 'idle', ms: 600 },
                      { key: 'swipe', ms: 1400 },
                      { key: 'committed', ms: 1800 },
                  ]
                : [
                      { key: 'idle', ms: 700 },
                      { key: 'click1', ms: 220 },
                      { key: 'click2', ms: 220 },
                      { key: 'committed', ms: 2000 },
                  ],
        [isCoarse],
    );

    const phase = useDemoLoop(phases, true);
    const swipeProgress =
        phase === 'swipe'
            ? Math.min(1, Math.abs(swipeOffset) / 72)
            : phase === 'committed'
              ? 1
              : 0;
    const offset = isCoarse ? swipeOffset : 0;
    const showPreview = phase === 'committed';
    const doublePulse = !isCoarse && (phase === 'click1' || phase === 'click2');

    useEffect(() => {
        if (!isCoarse || phase !== 'swipe') {
            setSwipeOffset(phase === 'committed' ? -72 : 0);
            return;
        }

        setSwipeOffset(0);
        const duration = 1200;
        let start: number | null = null;
        let frame = 0;

        const tick = (now: number) => {
            if (start === null) {
                start = now;
            }
            const t = Math.min(1, (now - start) / duration);
            const eased = 1 - (1 - t) ** 2;
            setSwipeOffset(-Math.round(eased * 72));
            if (t < 1) {
                frame = requestAnimationFrame(tick);
            }
        };

        frame = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(frame);
    }, [isCoarse, phase]);

    return (
        <div className="overflow-hidden rounded-xl bg-gradient-to-b from-muted/25 to-card/60 ring-1 ring-border/50">
            <div className="relative h-[9.5rem] px-3 pt-3">
                <div className="relative flex w-full justify-start">
                    {isCoarse && swipeProgress > 0 && (
                        <ChatSwipeReplyHint
                            progress={swipeProgress}
                            dragging={phase === 'swipe'}
                        />
                    )}
                    <TourMockPartnerBubble
                        body={sampleMessage}
                        className="relative z-10"
                        style={offset !== 0 ? { transform: `translateX(${offset}px)` } : undefined}
                    />
                    {!isCoarse && doublePulse && (
                        <span className="pointer-events-none absolute start-8 top-6 z-20 h-12 w-12 animate-ping rounded-full bg-brand/25" />
                    )}
                    {!isCoarse && phase === 'click2' && (
                        <span className="pointer-events-none absolute start-10 top-8 z-20 h-8 w-8 rounded-full bg-brand/40" />
                    )}
                </div>
                {!isCoarse && phase !== 'committed' && phase !== 'idle' && (
                    <div className="pointer-events-none absolute end-4 top-3 flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold text-muted-foreground ring-1 ring-border">
                        <MousePointerClick className="h-3 w-3" />
                        2×
                    </div>
                )}
            </div>

            <div
                className={cn(
                    'border-t border-border/60 px-3 transition-all duration-300',
                    showPreview ? 'max-h-24 py-2 opacity-100' : 'max-h-0 py-0 opacity-0',
                )}
            >
                <div className="flex items-stretch gap-2 overflow-hidden rounded-xl bg-muted/80 py-2 pe-2 ps-2 ring-1 ring-border/80">
                    <div className="w-[3px] shrink-0 self-stretch rounded-full bg-muted-foreground/45" />
                    <div className="min-w-0 flex-1">
                        <p className="text-[11px] font-semibold leading-tight text-brand">{partnerLabel}</p>
                        <p className="mt-0.5 line-clamp-1 text-[13px] text-foreground/80">{previewText}</p>
                    </div>
                </div>
            </div>
        </div>
    );
}

function TourSafetyIllustration({
    anonymousLabel,
    blockLabel,
    reportLabel,
}: {
    anonymousLabel: string;
    blockLabel: string;
    reportLabel: string;
}) {
    return (
        <div className="overflow-hidden rounded-b-[22px] rounded-t-xl bg-card shadow-md ring-1 ring-border">
            <div className="flex justify-center pt-2.5">
                <div className="h-1 w-10 rounded-full bg-border" />
            </div>

            <div className="px-5 pb-5 pt-2 text-center">
                <Avatar className="mx-auto h-16 w-16 ring-4 ring-muted">
                    <AvatarFallback className="bg-gradient-to-br from-brand/25 to-brand/5 text-xl font-semibold text-brand">
                        ?
                    </AvatarFallback>
                </Avatar>

                <h3 className="mt-3 text-lg font-bold text-foreground">{anonymousLabel}</h3>

                <p className="mt-1 flex items-center justify-center gap-1 text-xs text-muted-foreground">
                    <Shield className="h-3.5 w-3.5" />
                    <span className="h-3 w-24 rounded-full bg-muted" />
                </p>

                <div className="relative mt-5 flex flex-wrap justify-center gap-2">
                    <span className="pointer-events-none absolute -inset-1 animate-pulse rounded-2xl bg-brand/10" />
                    <div className="relative inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-2 text-xs font-semibold ring-2 ring-brand shadow-sm">
                        <ShieldBan className="h-3.5 w-3.5 shrink-0 text-red-600" />
                        {blockLabel}
                    </div>
                    <div className="relative inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-2 text-xs font-semibold ring-2 ring-brand shadow-sm">
                        <Shield className="h-3.5 w-3.5 shrink-0" />
                        {reportLabel}
                    </div>
                </div>
            </div>
        </div>
    );
}

function TourShareProfileIllustration({ shareLabel }: { shareLabel: string }) {
    return (
        <div className="overflow-hidden rounded-b-[22px] rounded-t-xl bg-card shadow-md ring-1 ring-border">
            <div className="flex justify-center pt-2.5">
                <div className="h-1 w-10 rounded-full bg-border" />
            </div>
            <div className="px-5 pb-5 pt-2 text-center">
                <Avatar className="mx-auto h-14 w-14 ring-4 ring-muted">
                    <AvatarFallback className="bg-gradient-to-br from-brand/25 to-brand/5 text-lg font-semibold text-brand">
                        ?
                    </AvatarFallback>
                </Avatar>
                <p className="mt-3 h-3 w-28 mx-auto rounded-full bg-muted" />
                <div className="relative mt-5">
                    <span className="pointer-events-none absolute -inset-2 animate-pulse rounded-2xl bg-brand/12" />
                    <div className="relative inline-flex w-full max-w-[240px] items-center justify-center gap-2 rounded-2xl border-2 border-brand bg-muted/50 px-4 py-3 text-sm font-semibold text-foreground shadow-sm">
                        <Share2 className="h-4 w-4 shrink-0 text-brand" />
                        {shareLabel}
                    </div>
                </div>
            </div>
        </div>
    );
}

function TourWallpaperIllustration() {
    return (
        <div className="flex items-center gap-3 rounded-xl bg-card p-4 ring-1 ring-border">
            <Palette className="h-10 w-10 shrink-0 text-brand" />
            <div className="grid flex-1 grid-cols-4 gap-1.5">
                {['#dfe6ed', '#ece8f5', '#e8f0e8', '#2a3140'].map((c) => (
                    <div
                        key={c}
                        className="chat-wp-surface aspect-square rounded-md ring-1 ring-border/50"
                        data-chat-wp-pattern="dots"
                        data-chat-wp-color="mist"
                        style={c === '#dfe6ed' ? undefined : { backgroundColor: c, backgroundImage: 'none' }}
                    />
                ))}
            </div>
        </div>
    );
}

function TourIllustration({
    step,
    anonymousLabel,
    blockLabel,
    reportLabel,
    shareLabel,
    sampleMessage,
    partnerLabel,
    replyPreview,
    holdHint,
    contextHint,
}: {
    step: number;
    anonymousLabel: string;
    blockLabel: string;
    reportLabel: string;
    shareLabel: string;
    sampleMessage: string;
    partnerLabel: string;
    replyPreview: string;
    holdHint: string;
    contextHint: string;
}) {
    switch (step) {
        case 0:
            return (
                <div className="relative flex h-44 items-center justify-center">
                    <div className="absolute inset-4 rounded-3xl bg-gradient-to-br from-brand/25 via-brand/10 to-transparent" />
                    <MessageCircle className="relative h-20 w-20 text-brand animate-pulse" />
                    <Sparkles className="absolute end-8 top-6 h-6 w-6 text-amber-500 animate-bounce" />
                </div>
            );
        case 1:
            return <TourEndChatIllustration />;
        case 2:
            return (
                <TourReactionIllustration
                    sampleMessage={sampleMessage}
                    holdHint={holdHint}
                />
            );
        case 3:
            return (
                <TourReplyIllustration
                    sampleMessage={sampleMessage}
                    partnerLabel={partnerLabel}
                    previewText={replyPreview}
                />
            );
        case 4:
            return (
                <TourSafetyIllustration
                    anonymousLabel={anonymousLabel}
                    blockLabel={blockLabel}
                    reportLabel={reportLabel}
                />
            );
        case 5:
            return <TourShareProfileIllustration shareLabel={shareLabel} />;
        case 6:
            return <TourWallpaperIllustration />;
        default:
            return null;
    }
}

function tourDescriptionKey(step: number, isCoarse: boolean): string {
    if (step === 2) {
        return isCoarse ? 'chat.tour.reactionsDescMobile' : 'chat.tour.reactionsDescDesktop';
    }
    if (step === 3) {
        return isCoarse ? 'chat.tour.replyDescMobile' : 'chat.tour.replyDescDesktop';
    }
    const map: Record<number, (typeof DESC_KEYS)[number]> = {
        0: DESC_KEYS[0],
        1: DESC_KEYS[1],
        4: DESC_KEYS[2],
        5: DESC_KEYS[3],
        6: DESC_KEYS[4],
    };
    return map[step] ?? DESC_KEYS[0];
}

export function ChatOnboardingTour({ open, onClose }: ChatOnboardingTourProps) {
    const { t } = useTranslation();
    const [step, setStep] = useState(0);
    const isCoarse = useMediaQuery('(pointer: coarse)');

    useEffect(() => {
        if (open) setStep(0);
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    const finish = () => {
        markChatTourSeen();
        onClose();
    };

    const handleSkip = () => {
        if (step === 0) return;
        finish();
    };

    const handleBackdrop = () => {
        if (step === 0) return;
        finish();
    };

    const handleNext = () => {
        if (step >= STEP_COUNT - 1) {
            finish();
            return;
        }
        setStep((s) => s + 1);
    };

    const sampleMessage = t('chat.tour.sampleMessage');
    const descKey = tourDescriptionKey(step, isCoarse);

    if (!open) return null;

    const isFirstStep = step === 0;
    const isLastStep = step >= STEP_COUNT - 1;

    return createPortal(
        <div className="fixed inset-0 z-[250] flex items-end justify-center sm:items-center">
            <button
                type="button"
                className={cn(
                    'absolute inset-0 bg-black/55 backdrop-blur-[2px]',
                    isFirstStep && 'cursor-default',
                )}
                aria-label={isFirstStep ? undefined : t('chat.tour.skip')}
                onClick={handleBackdrop}
            />

            <div
                role="dialog"
                aria-modal="true"
                className={cn(
                    'relative z-10 mx-auto w-full max-w-[430px] overflow-hidden bg-card shadow-2xl',
                    'animate-in fade-in slide-in-from-bottom-8 duration-300',
                    'rounded-t-[28px] sm:rounded-2xl',
                    'max-h-[min(92dvh,640px)]',
                )}
            >
                <div className="flex justify-center pt-3">
                    <div className="h-1 w-10 rounded-full bg-border" />
                </div>

                <div className="flex gap-1.5 px-6 pt-4">
                    {Array.from({ length: STEP_COUNT }).map((_, i) => (
                        <div
                            key={i}
                            className={cn(
                                'h-1 flex-1 rounded-full transition-all duration-300',
                                i <= step ? 'bg-brand' : 'bg-muted',
                            )}
                        />
                    ))}
                </div>

                <div key={step} className="animate-in fade-in slide-in-from-end-4 px-6 py-5 duration-300">
                    <TourIllustration
                        step={step}
                        anonymousLabel={t('common.anonymous')}
                        blockLabel={t('safety.block')}
                        reportLabel={t('safety.report')}
                        shareLabel={t('chat.shareProfile')}
                        sampleMessage={sampleMessage}
                        partnerLabel={t('chat.replyQuotePartner')}
                        replyPreview={sampleMessage}
                        holdHint={t('chat.tour.holdHint')}
                        contextHint={t('chat.tour.contextHint')}
                    />
                    <h2 className="mt-5 text-xl font-bold text-foreground">{t(TITLE_KEYS[step])}</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">{t(descKey)}</p>
                </div>

                <div className="flex items-center justify-between gap-3 border-t border-border/80 px-6 py-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                    {isFirstStep ? (
                        <div className="w-[4.5rem]" aria-hidden />
                    ) : (
                        <Button type="button" variant="ghost" onClick={handleSkip}>
                            {t('chat.tour.skip')}
                        </Button>
                    )}
                    <div className="flex gap-2">
                        {step > 0 && (
                            <Button type="button" variant="outline" onClick={() => setStep((s) => s - 1)}>
                                <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                {t('chat.tour.back')}
                            </Button>
                        )}
                        <Button type="button" onClick={handleNext}>
                            {isLastStep ? t('chat.tour.done') : t('chat.tour.next')}
                            {!isLastStep && <ChevronRight className="h-4 w-4 ms-1 rtl:rotate-180" />}
                        </Button>
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}
