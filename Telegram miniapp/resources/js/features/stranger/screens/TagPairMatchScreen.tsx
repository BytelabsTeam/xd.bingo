import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    fetchTagPairMatchCompatibility,
    fetchTagPairMatchMeta,
    findTagPairMatch,
    isTagPairMatchNoneFoundError,
    type TagPairMatchCandidate,
    type TagPairMatchMeta,
} from '@/features/stranger/api/tagPairMatchApi';
import { useTypewriterText } from '@/features/stranger/hooks/useTypewriterText';
import { IconChat, IconMatchHeart, IconRetry } from '@/components/ui/AppIcon';
import { openDirectMessageModal } from '@/features/stranger/controllers/directMessageController';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { beginLikeFlow } from '@/features/stranger/controllers/likesController';
import { getDefaultAvatarUrl, getMiniappConfig } from '@/features/stranger/helpers';
import { photosForDisplay } from '@/features/stranger/helpers/profilePhotos';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { resolveCoreAssetUrl } from '@/platform/api/coreMappers';
import { handlePlanGate, isPlanGateError } from '@/platform/errors/planGate';
import { handleFeatureDisabled, isFeatureDisabledError } from '@/platform/errors/featureDisabled';
import { hapticImpact, hapticSelectionChanged } from '@/platform/telegram/haptics';

type Phase = 'idle' | 'searching' | 'success';

const SHOP_PREVIEW_PHOTOS = [
    '/images/shop-icons/shop-icon-1-v1.jpg',
    '/images/shop-icons/shop-icon-2-v1.jpg',
    '/images/shop-icons/shop-icon-3-v1.jpg',
    '/images/shop-icons/shop-icon-4-v1.jpg',
] as const;

function resolvePhoto(c: TagPairMatchCandidate | null | undefined): string {
    const raw = c?.photo_url || c?.avatar_url || null;
    const fromCore = raw ? (resolveCoreAssetUrl(raw) ?? raw) : undefined;
    return fromCore || getDefaultAvatarUrl(c?.gender) || getDefaultAvatarUrl();
}

function getPreviewPhotos(): string[] {
    const config = getMiniappConfig();
    const candidates = [
        config.defaultFemaleAvatarUrl,
        config.defaultMaleAvatarUrl,
        config.defaultAvatarUrl,
        ...SHOP_PREVIEW_PHOTOS,
    ];
    return candidates.filter(
        (url, index, all): url is string => Boolean(url) && all.indexOf(url) === index,
    );
}

export function TagPairMatchScreen() {
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const showToast = useStrangerStore((s) => s.showToast);

    const [meta, setMeta] = useState<TagPairMatchMeta | null>(null);
    const [phase, setPhase] = useState<Phase>('idle');
    const [displayPartner, setDisplayPartner] = useState<TagPairMatchCandidate | null>(null);
    const [matched, setMatched] = useState<TagPairMatchCandidate | null>(null);
    const [finding, setFinding] = useState(false);
    const [dealKey, setDealKey] = useState(0);
    const [compatibilityText, setCompatibilityText] = useState<string | null>(null);
    const [compatibilityLoading, setCompatibilityLoading] = useState(false);
    const animRef = useRef<number | null>(null);
    const lastHapticUserId = useRef<number | null>(null);
    const compatibilityRequestRef = useRef(0);

    const matchedUserId = matched?.user_id ?? null;
    const likeBusy = useStrangerStore((s) =>
        matchedUserId != null ? Boolean(s.likeBusyByUserId[matchedUserId]) : false,
    );
    const alreadyLiked = useStrangerStore((s) =>
        matchedUserId != null ? Boolean(s.likeStatusByUserId[matchedUserId]) : false,
    );

    const previewPhotos = useMemo(() => getPreviewPhotos(), []);
    const [previewIdx, setPreviewIdx] = useState(0);

    useEffect(() => {
        if (phase !== 'idle' || previewPhotos.length <= 1) return undefined;
        const id = window.setInterval(() => {
            setPreviewIdx((current) => (current + 1) % previewPhotos.length);
        }, 3200);
        return () => window.clearInterval(id);
    }, [phase, previewPhotos.length]);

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
        void fetchTagPairMatchCompatibility(runId)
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

    useEffect(() => {
        void fetchTagPairMatchMeta()
            .then(setMeta)
            .catch((err) => {
                if (isFeatureDisabledError(err)) {
                    handleFeatureDisabled(err);
                    return;
                }
                showToast(err instanceof Error ? err.message : 'خطایی رخ داد', 'error');
            });
        return () => stopAnim();
    }, [showToast, stopAnim]);

    const runReelAnimation = useCallback(
        (reel: TagPairMatchCandidate[], winner: TagPairMatchCandidate) => {
            stopAnim();
            setPhase('searching');
            setMatched(null);
            lastHapticUserId.current = null;
            hapticImpact('medium');

            const frames = (reel.length > 0 ? reel : []).filter(
                (c) => c.user_id !== winner.user_id,
            );

            const revealWinner = () => {
                setDisplayPartner(winner);
                setDealKey((k) => k + 1);
                setMatched(winner);
                setPhase('success');
                animRef.current = null;
                hapticImpact('heavy');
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
                if (frame.user_id !== lastHapticUserId.current) {
                    lastHapticUserId.current = frame.user_id;
                    hapticSelectionChanged();
                }
                idx += 1;

                if (idx >= frames.length) {
                    animRef.current = window.setTimeout(revealWinner, 280);
                    return;
                }

                const t = idx / frames.length;
                const delay = 55 + t * t * 150;
                animRef.current = window.setTimeout(showNext, delay);
            };

            showNext();
        },
        [stopAnim],
    );

    const handleFind = async () => {
        if (finding || phase === 'searching') return;
        if (!requirePrimaryFaceReady()) return;
        setFinding(true);
        resetCompatibility();
        try {
            const result = await findTagPairMatch();
            if (result.charged_coins > 0) {
            }
            setMeta((prev) =>
                prev
                    ? { ...prev, free_uses_remaining: result.free_uses_remaining }
                    : {
                          free_uses_total: 4,
                          free_uses_remaining: result.free_uses_remaining,
                          run_coins: result.charged_coins,
                          reel_size: result.reel.length,
                          enabled: true,
                      },
            );
            prefetchCompatibility(result.run_id);
            runReelAnimation(result.reel, result.match);
        } catch (err) {
            setPhase('idle');
            setDisplayPartner(null);
            resetCompatibility();
            if (isTagPairMatchNoneFoundError(err)) {
                showToast('امروز مچی پیدا نشد. فردا دوباره سر بزن.', 'warning');
            } else if (isPlanGateError(err)) {
                handlePlanGate(err);
            } else if (isFeatureDisabledError(err)) {
                handleFeatureDisabled(err);
            } else {
                showToast(err instanceof Error ? err.message : 'مچ پیدا نشد', 'error');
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
        resetCompatibility();
        hapticImpact('light');
    };

    const handleChatNow = () => {
        if (!matched) return;
        hapticImpact('medium');
        openDirectMessageModal({
            userId: matched.user_id,
            displayName: matched.display_name || 'کاربر',
            isVerified: matched.is_verified,
        });
    };

    const handleLike = () => {
        if (!matched || alreadyLiked || likeBusy) return;
        hapticImpact('medium');
        void beginLikeFlow(matched.user_id);
    };

    const freeRemaining = meta?.free_uses_remaining ?? 0;
    const partnerPhoto = displayPartner ? resolvePhoto(displayPartner) : '';
    const isShuffling = phase === 'searching';
    const isMatched = phase === 'success';
    const showCompatibility =
        isMatched && (compatibilityLoading || Boolean(compatibilityText));

    // Back = viewer (always clear). Front = partner preview; blurred until match.
    const selfPhoto = useMemo(() => {
        if (!cachedProfile) {
            return getDefaultAvatarUrl();
        }
        return photosForDisplay(cachedProfile)[0]
            || cachedProfile.avatar_url
            || getDefaultAvatarUrl(cachedProfile.gender);
    }, [cachedProfile]);

    const clearSrc = phase === 'idle'
        ? (previewPhotos[previewIdx] || getDefaultAvatarUrl(cachedProfile?.gender))
        : (partnerPhoto || getDefaultAvatarUrl());

    const findLabel = finding || phase === 'searching'
        ? '…'
        : 'پیدا کردن مچ';
    const findAria = finding || phase === 'searching'
        ? 'در حال جستجو'
        : freeRemaining > 0
          ? `پیدا کردن مچ، ${freeRemaining.toLocaleString('fa-IR')} بار رایگان`
          : 'پیدا کردن مچ';

    return (
        <section
            id="screen-tag-pair-match"
            className="screen active screen-tag-pair-match screen-tag-pair-match--brutal"
        >
            <div className="tpm-brutal">
                <header className="tpm-brutal__header">
                    <span className="tpm-brutal__header-spacer" aria-hidden="true" />

                    <h1 className="tpm-brutal__title">مچ هوشمند</h1>

                    <span className="tpm-brutal__header-spacer" aria-hidden="true" />
                </header>

                <div
                    className={`tpm-brutal__stack${isShuffling ? ' is-shuffling' : ''}${isMatched ? ' is-matched' : ''}`}
                >
                    <div className="tpm-brutal__card tpm-brutal__card--self" aria-hidden="true">
                        <img src={selfPhoto} alt="" draggable={false} />
                    </div>
                    <div
                        className={`tpm-brutal__card tpm-brutal__card--partner${isMatched ? ' is-revealed' : ' is-mystery'}`}
                    >
                        <img
                            key={`${displayPartner?.user_id ?? previewIdx}-${dealKey}`}
                            src={clearSrc}
                            alt=""
                            className={isShuffling ? 'is-dealing' : isMatched ? 'is-land' : undefined}
                            draggable={false}
                        />
                        {!isMatched ? <span className="tpm-brutal__frost" aria-hidden="true" /> : null}
                    </div>
                </div>

                <div className="tpm-brutal__copy">
                    {phase === 'success' ? (
                        <>
                            <h2 className="tpm-brutal__headline">
                                {matched?.display_name || 'مچ جدید'}
                            </h2>
                            {showCompatibility ? (
                                <div className="tpm-brutal__why" aria-live="polite">
                                    {compatibilityText ? (
                                        <p>
                                            {typedCompatibility}
                                            {isTypingCompatibility ? (
                                                <span className="tpm-brutal__cursor" aria-hidden="true" />
                                            ) : null}
                                        </p>
                                    ) : (
                                        <p>
                                            در حال آماده‌سازی…
                                            <span className="tpm-brutal__cursor" aria-hidden="true" />
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <p className="tpm-brutal__sub">
                                    ۲۴ ساعت فرصت داری با مچ جدیدت شروع کنی
                                </p>
                            )}
                        </>
                    ) : (
                        <>
                            <h2 className="tpm-brutal__headline">مچ مناسبت اینجاست</h2>
                            <p className="tpm-brutal__sub">
                                {phase === 'searching'
                                    ? 'در حال جستجو…'
                                    : 'بر اساس علایق و ترجیحاتت، مناسب‌ترین گزینه رو برات انتخاب می‌کنیم.'}
                            </p>
                        </>
                    )}
                </div>

                <div className="tpm-brutal__actions">
                    {phase === 'success' ? (
                        <div className="tpm-brutal__success-row">
                            <button
                                type="button"
                                className="tpm-brutal__retry"
                                onClick={handleKeepSwiping}
                            >
                                <IconRetry width={18} height={18} aria-hidden="true" />
                                جستجوی دوباره
                            </button>
                            <button
                                type="button"
                                className="tpm-brutal__action tpm-brutal__action--message"
                                aria-label="ارسال پیام"
                                onClick={handleChatNow}
                            >
                                <IconChat width={22} height={22} />
                            </button>
                            <button
                                type="button"
                                className={`tpm-brutal__action tpm-brutal__action--like${alreadyLiked ? ' is-liked' : ''}`}
                                disabled={likeBusy || alreadyLiked}
                                aria-label={alreadyLiked ? 'لایک شده' : 'لایک'}
                                onClick={handleLike}
                            >
                                {likeBusy ? (
                                    <span className="tpm-brutal__spinner" aria-hidden="true" />
                                ) : (
                                    <IconMatchHeart filled width={22} height={22} />
                                )}
                            </button>
                        </div>
                    ) : (
                        <button
                            type="button"
                            className="tpm-brutal__cta"
                            disabled={finding || phase === 'searching'}
                            aria-label={findAria}
                            onClick={() => void handleFind()}
                        >
                            {findLabel}
                        </button>
                    )}
                </div>
            </div>
        </section>
    );
}
