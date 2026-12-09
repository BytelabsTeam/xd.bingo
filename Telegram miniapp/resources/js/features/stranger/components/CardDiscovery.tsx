import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import type { UserListItem } from '@/platform/api/types';
import {
    IconChat,
    IconClose,
    IconMapPin,
    IconMatchHeart,
    IconSearch,
} from '@/components/ui/AppIcon';
import { chatThreadPath } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import { openDirectMessageModal } from '../controllers/directMessageController';
import {
    discoveryRailLength,
    isDiscoveryEndSlideIndex,
    shouldPrefetchDiscoveryPage,
} from '../helpers/discoveryRail';
import {
    resolveDiscoveryCardResume,
    saveDiscoveryCardResume,
    saveDiscoveryExhaustedResume,
} from '../helpers/gridDiscoveryScroll';
import { photosForDisplay } from '../helpers/profilePhotos';
import { markDiscoveryExhausted, markDiscoverySeen } from '../controllers/usersController';
import { DiscoveryFilterSheet } from './DiscoveryFilterSheet';
import { DiscoveryHeader } from './DiscoveryHeader';
import { DiscoveryListFooter } from './DiscoveryListFooter';
import { shouldShowFirstChatBadge } from './FirstChatBadge';
import { useStrangerStore } from '../state/strangerStore';

const CARD_COLORS = ['#C5CFFF', '#9FE7E0', '#FFB7C5'] as const;
const SWIPE_THRESHOLD = 90;
const EXIT_MS = 420;
const PRELOAD_AHEAD = 2;
const LIKE_BURST_MS = 900;

function likeDragProgress(dragX: number): number {
    if (dragX <= 0) return 0;
    return Math.min(1, dragX / SWIPE_THRESHOLD);
}

interface CardDiscoveryProps {
    users: UserListItem[];
    onOpenProfile: (userId: number) => void;
    onLike: (item: UserListItem) => void;
    onLoadMore: () => void;
    onRefresh: () => void;
    canLoadMore: boolean;
}

function locationLabel(user: UserListItem): string {
    const city = user.city?.name_fa || user.city?.name_en;
    const province = user.province?.name_fa || user.province?.name_en;
    return city || province || '';
}

function ChatActionSpinner() {
    return <span className="dc-brutal-btn-spinner" aria-hidden="true" />;
}

function BrutalCardFace({
    user,
    color,
    dragX = 0,
    dragging = false,
    exiting = false,
    exitDir = 0,
    likeBurstId = 0,
    onOpenProfile,
    onPass,
    onLike,
    onMessage,
}: {
    user: UserListItem;
    color: string;
    dragX?: number;
    dragging?: boolean;
    exiting?: boolean;
    exitDir?: number;
    likeBurstId?: number;
    onOpenProfile: (id: number) => void;
    onPass: () => void;
    onLike: () => void;
    onMessage: () => void;
}) {
    const likeBusy = useStrangerStore((s) => Boolean(s.likeBusyByUserId[user.user_id]));
    const alreadyLiked = useStrangerStore((s) => Boolean(s.likeStatusByUserId[user.user_id]));
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const photos = photosForDisplay(user);
    const photoUrl = photos[0];
    const isNew = shouldShowFirstChatBadge(user, {
        isActiveChatPartner: user.is_active_chat_partner,
    });
    const nameAgeLabel = user.age != null
        ? `${user.display_name || 'کاربر'} -${user.age}`
        : (user.display_name || 'کاربر');
    const place = locationLabel(user);

    const rotate = dragX * 0.05;
    const style: CSSProperties = {
        background: color,
        transform: exiting
            ? `translateX(${exitDir * 135}%) rotate(${exitDir * 26}deg) scale(0.94)`
            : `translateX(${dragX}px) rotate(${rotate}deg)`,
        transition: dragging
            ? 'none'
            : `transform ${EXIT_MS}ms cubic-bezier(0.22, 1, 0.36, 1)`,
        pointerEvents: exiting ? 'none' : undefined,
        zIndex: exiting ? 5 : undefined,
    };

    const dragProgress = !exiting && likesEnabled && !alreadyLiked
        ? likeDragProgress(dragX)
        : 0;
    const showDragHeart = dragProgress > 0.04;

    return (
        <article
            className={`dc-brutal-card dc-brutal-card--front${exiting ? ' is-exiting' : ''}${dragging ? ' is-dragging' : ''}`}
            style={style}
            onClick={() => {
                if (exiting || dragging) return;
                onOpenProfile(user.user_id);
            }}
            role="presentation"
        >
            <div className="dc-brutal-card__photo">
                {isNew ? <span className="dc-brutal-card__new">جدید</span> : null}
                {photoUrl ? (
                    <img src={photoUrl} alt="" draggable={false} />
                ) : (
                    <div className="dc-brutal-card__photo-empty" aria-hidden="true" />
                )}

                {showDragHeart ? (
                    <span
                        className="dc-brutal-card__like-hint"
                        style={{
                            opacity: dragProgress,
                            transform: `scale(${0.45 + dragProgress * 0.55})`,
                        }}
                        aria-hidden="true"
                    >
                        <IconMatchHeart filled width={108} height={108} />
                    </span>
                ) : null}

                {likeBurstId > 0 ? (
                    <span
                        key={likeBurstId}
                        className="dc-brutal-card__like-burst"
                        aria-hidden="true"
                    >
                        <IconMatchHeart filled width={112} height={112} />
                    </span>
                ) : null}

                <div className="dc-brutal-card__info">
                    <p className="dc-brutal-card__name">{nameAgeLabel}</p>
                    {place ? (
                        <p className="dc-brutal-card__place">
                            <IconMapPin width={12} height={12} />
                            <span>{place}</span>
                        </p>
                    ) : null}
                </div>
            </div>

            <div className="dc-brutal-card__actions" onClick={(e) => e.stopPropagation()}>
                <button
                    type="button"
                    className="dc-brutal-action dc-brutal-action--pass"
                    aria-label="رد"
                    onClick={onPass}
                >
                    <IconClose width={22} height={22} />
                </button>

                <button
                    type="button"
                    className="dc-brutal-action dc-brutal-action--message"
                    aria-label={user.is_active_chat_partner ? 'باز کردن گفتگو' : 'پیام'}
                    onClick={onMessage}
                >
                    <IconChat width={22} height={22} />
                </button>

                {likesEnabled ? (
                    <button
                        type="button"
                        className={`dc-brutal-action dc-brutal-action--like${alreadyLiked ? ' is-liked' : ''}`}
                        aria-label={alreadyLiked ? 'لایک شده' : 'لایک'}
                        disabled={likeBusy || alreadyLiked}
                        onClick={onLike}
                    >
                        {likeBusy ? (
                            <ChatActionSpinner />
                        ) : (
                            <IconMatchHeart filled width={22} height={22} />
                        )}
                    </button>
                ) : null}
            </div>
        </article>
    );
}

function PeekCard({
    user,
    color,
    offset,
    promoting = false,
}: {
    user: UserListItem;
    color: string;
    offset: number;
    promoting?: boolean;
}) {
    const photos = photosForDisplay(user);
    const photoUrl = photos[0];
    const nameAgeLabel = user.age != null
        ? `${user.display_name || 'کاربر'} -${user.age}`
        : (user.display_name || 'کاربر');
    const place = locationLabel(user);

    return (
        <div
            className={[
                'dc-brutal-card',
                'dc-brutal-card--peek',
                `dc-brutal-card--peek-${offset}`,
                promoting ? 'is-promoting' : '',
            ].filter(Boolean).join(' ')}
            style={{ background: color }}
            aria-hidden="true"
        >
            <div className="dc-brutal-card__photo">
                {photoUrl ? (
                    <img src={photoUrl} alt="" draggable={false} decoding="async" />
                ) : (
                    <div className="dc-brutal-card__photo-empty" aria-hidden="true" />
                )}
                <div className="dc-brutal-card__info">
                    <p className="dc-brutal-card__name">{nameAgeLabel}</p>
                    {place ? (
                        <p className="dc-brutal-card__place">
                            <IconMapPin width={12} height={12} />
                            <span>{place}</span>
                        </p>
                    ) : null}
                </div>
            </div>
            <div className="dc-brutal-card__actions dc-brutal-card__actions--peek" aria-hidden="true" />
        </div>
    );
}

function preloadUserPhotos(users: UserListItem[], fromIndex: number, count: number): void {
    for (let i = 1; i <= count; i += 1) {
        const user = users[fromIndex + i];
        if (!user) continue;
        const url = photosForDisplay(user)[0];
        if (!url) continue;
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
    }
}

export function CardDiscovery({
    users,
    onOpenProfile,
    onLike,
    onLoadMore,
    onRefresh,
    canLoadMore,
}: CardDiscoveryProps) {
    const discoveryPortalActive = useStrangerStore(
        (s) => s.currentScreen === 'users' && s.activeBottomTab === 'discover',
    );
    const usersLoading = useStrangerStore((s) => s.usersLoading);
    const discoveryExhausted = useStrangerStore((s) => s.discoveryExhausted);
    const filterSheetOpen = useStrangerStore((s) => s.discoveryFilterSheetOpen);

    const [currentIndex, setCurrentIndex] = useState(() =>
        resolveDiscoveryCardResume(users, canLoadMore),
    );
    const [dragX, setDragX] = useState(0);
    const [dragging, setDragging] = useState(false);
    const [exiting, setExiting] = useState<{ dir: number } | null>(null);
    const [likeBurstId, setLikeBurstId] = useState(0);

    const viewportRef = useRef<HTMLDivElement>(null);
    const currentIndexRef = useRef(currentIndex);
    const usersRef = useRef(users);
    const canLoadMoreRef = useRef(canLoadMore);
    const onLoadMoreRef = useRef(onLoadMore);
    const onLikeRef = useRef(onLike);
    const handleLikeRef = useRef<() => void>(() => undefined);
    const exitingRef = useRef(false);
    const exitTimerRef = useRef<number | null>(null);
    const likeBurstTimerRef = useRef<number | null>(null);
    const touchStartRef = useRef<{ x: number; y: number } | null>(null);
    const dragAxisRef = useRef<'x' | 'y' | null>(null);
    const dragXRef = useRef(0);

    const hasEndSlide = !canLoadMore && users.length > 0;
    const railLength = discoveryRailLength(users.length, canLoadMore);
    const onEndSlide = isDiscoveryEndSlideIndex(currentIndex, users.length, canLoadMore);
    const currentUser = !onEndSlide ? users[currentIndex] : undefined;

    useEffect(() => { currentIndexRef.current = currentIndex; }, [currentIndex]);
    useEffect(() => { usersRef.current = users; }, [users]);
    useEffect(() => { canLoadMoreRef.current = canLoadMore; }, [canLoadMore]);
    useEffect(() => { onLoadMoreRef.current = onLoadMore; }, [onLoadMore]);
    useEffect(() => { onLikeRef.current = onLike; }, [onLike]);

    // While the filter sheet is open, freeze any in-progress card drag.
    useEffect(() => {
        if (!filterSheetOpen) {
            return;
        }
        touchStartRef.current = null;
        dragAxisRef.current = null;
        dragXRef.current = 0;
        setDragX(0);
        setDragging(false);
    }, [filterSheetOpen]);

    useEffect(() => {
        if (railLength <= 0) return;
        if (currentIndex >= railLength) {
            setCurrentIndex(railLength - 1);
        }
    }, [railLength, currentIndex]);

    useEffect(() => {
        const endSlide = isDiscoveryEndSlideIndex(
            currentIndex,
            users.length,
            canLoadMore,
        );
        if (endSlide) {
            saveDiscoveryExhaustedResume(currentIndex);
            void markDiscoveryExhausted();
            return;
        }
        const cardUserId = users[currentIndex]?.user_id ?? null;
        saveDiscoveryCardResume(
            currentIndex,
            cardUserId,
            { listExhausted: false },
        );
        // Contract 8.0.0 — record each card actually shown (not list fetch).
        if (cardUserId != null && cardUserId > 0) {
            void markDiscoverySeen(cardUserId);
        }
    }, [currentIndex, users, canLoadMore]);

    // Remap resume when the list grows (cold start / multi-page fill).
    useLayoutEffect(() => {
        if (users.length === 0) return;
        const resume = resolveDiscoveryCardResume(users, canLoadMore);
        if (resume === currentIndexRef.current) return;
        currentIndexRef.current = resume;
        setCurrentIndex(resume);
    }, [users.length, canLoadMore]);

    const goNext = useCallback(() => {
        const next = Math.min(currentIndexRef.current + 1, Math.max(0, railLength - 1));
        currentIndexRef.current = next;
        setCurrentIndex(next);
        setDragX(0);
        setExiting(null);
        setLikeBurstId(0);
        exitingRef.current = false;
        const nextIsEnd = isDiscoveryEndSlideIndex(
            next,
            usersRef.current.length,
            canLoadMoreRef.current,
        );
        if (nextIsEnd) {
            saveDiscoveryExhaustedResume(next);
        } else {
            saveDiscoveryCardResume(next, usersRef.current[next]?.user_id ?? null, {
                listExhausted: false,
            });
        }
        preloadUserPhotos(usersRef.current, next, PRELOAD_AHEAD);
        if (shouldPrefetchDiscoveryPage(next, usersRef.current.length, canLoadMoreRef.current)) {
            onLoadMoreRef.current();
        }
    }, [railLength]);

    const animateExit = useCallback((dir: number, after?: () => void) => {
        if (exitingRef.current || onEndSlide) return;
        exitingRef.current = true;
        setDragging(false);

        // Double rAF so the browser paints the current drag pose before the exit transform.
        window.requestAnimationFrame(() => {
            window.requestAnimationFrame(() => {
                if (!exitingRef.current) return;
                setExiting({ dir });
                if (exitTimerRef.current != null) {
                    window.clearTimeout(exitTimerRef.current);
                }
                exitTimerRef.current = window.setTimeout(() => {
                    exitTimerRef.current = null;
                    after?.();
                    goNext();
                }, EXIT_MS);
            });
        });
    }, [goNext, onEndSlide]);

    useEffect(() => () => {
        if (exitTimerRef.current != null) {
            window.clearTimeout(exitTimerRef.current);
        }
        if (likeBurstTimerRef.current != null) {
            window.clearTimeout(likeBurstTimerRef.current);
        }
    }, []);

    // Keep the next two card photos warm in the browser cache.
    useEffect(() => {
        if (onEndSlide) return;
        preloadUserPhotos(users, currentIndex, PRELOAD_AHEAD);
    }, [users, currentIndex, onEndSlide]);

    const handlePass = useCallback(() => {
        animateExit(-1);
    }, [animateExit]);

    const triggerLikeBurst = useCallback(() => {
        setLikeBurstId((n) => n + 1);
        if (likeBurstTimerRef.current != null) {
            window.clearTimeout(likeBurstTimerRef.current);
        }
        likeBurstTimerRef.current = window.setTimeout(() => {
            likeBurstTimerRef.current = null;
            setLikeBurstId(0);
        }, LIKE_BURST_MS);
    }, []);

    const handleLike = useCallback(() => {
        if (exitingRef.current) return;
        const user = usersRef.current[currentIndexRef.current];
        if (!user) return;
        const alreadyLiked = Boolean(useStrangerStore.getState().likeStatusByUserId[user.user_id]);
        if (!alreadyLiked) {
            triggerLikeBurst();
        }
        onLikeRef.current(user);
        // Like flies the card off to the right, then advances — same dismiss as Pass.
        animateExit(1);
    }, [triggerLikeBurst, animateExit]);

    useEffect(() => {
        handleLikeRef.current = handleLike;
    }, [handleLike]);

    const handleMessage = useCallback(() => {
        const user = usersRef.current[currentIndexRef.current];
        if (!user) return;
        if (user.is_active_chat_partner) {
            if (user.chat_session_id) {
                navigateTo(chatThreadPath(user.chat_session_id));
            } else {
                onOpenProfile(user.user_id);
            }
            return;
        }
        openDirectMessageModal({
            userId: user.user_id,
            displayName: user.display_name || 'کاربر',
            isVerified: Boolean(user.is_verified),
        });
    }, [onOpenProfile]);

    // Horizontal swipe: left = pass, right = like
    useEffect(() => {
        if (!discoveryPortalActive || filterSheetOpen) return undefined;
        const el = viewportRef.current;
        if (!el) return undefined;

        const onStart = (e: TouchEvent) => {
            if (exitingRef.current) return;
            touchStartRef.current = { x: e.touches[0].clientX, y: e.touches[0].clientY };
            dragAxisRef.current = null;
            dragXRef.current = 0;
            setDragging(false);
        };

        const onMove = (e: TouchEvent) => {
            if (!touchStartRef.current || exitingRef.current) return;
            const dx = e.touches[0].clientX - touchStartRef.current.x;
            const dy = e.touches[0].clientY - touchStartRef.current.y;
            if (!dragAxisRef.current) {
                if (Math.abs(dx) > 8 || Math.abs(dy) > 8) {
                    dragAxisRef.current = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
                    if (dragAxisRef.current === 'x') setDragging(true);
                }
                return;
            }
            if (dragAxisRef.current === 'x') {
                e.preventDefault();
                dragXRef.current = dx;
                setDragX(dx);
            }
        };

        const onEnd = () => {
            if (dragAxisRef.current === 'x') {
                const dx = dragXRef.current;
                if (dx <= -SWIPE_THRESHOLD) {
                    animateExit(-1);
                } else if (dx >= SWIPE_THRESHOLD) {
                    handleLikeRef.current();
                } else {
                    setDragX(0);
                    setDragging(false);
                }
            } else {
                setDragging(false);
            }
            touchStartRef.current = null;
            dragAxisRef.current = null;
            // Keep dragX while exiting so the fly-out continues from the release point.
            if (!exitingRef.current) {
                dragXRef.current = 0;
            }
        };

        el.addEventListener('touchstart', onStart, { passive: true });
        el.addEventListener('touchmove', onMove, { passive: false });
        el.addEventListener('touchend', onEnd, { passive: true });
        el.addEventListener('touchcancel', onEnd, { passive: true });
        return () => {
            el.removeEventListener('touchstart', onStart);
            el.removeEventListener('touchmove', onMove);
            el.removeEventListener('touchend', onEnd);
            el.removeEventListener('touchcancel', onEnd);
        };
    }, [discoveryPortalActive, filterSheetOpen, animateExit]);

    const showNearEndLoading =
        canLoadMore
        && usersLoading
        && users.length > 0
        && currentIndex >= Math.max(0, users.length - 2);

    const frontColor = CARD_COLORS[currentIndex % CARD_COLORS.length];
    const peek1User = users[currentIndex + 1];
    const peek2User = users[currentIndex + 2];
    const peek1Color = CARD_COLORS[(currentIndex + 1) % CARD_COLORS.length];
    const peek2Color = CARD_COLORS[(currentIndex + 2) % CARD_COLORS.length];
    const isExiting = Boolean(exiting);

    const viewport = (
        <div
            className="dc-viewport dc-viewport--brutal"
            ref={viewportRef}
            hidden={!discoveryPortalActive}
            aria-hidden={!discoveryPortalActive}
        >
            <DiscoveryHeader
                progressCurrentIndex={currentIndex}
                progressTotalCards={users.length}
                progressOnEndSlide={onEndSlide}
            />

            {users.length === 0 ? (
                <div id="discover-empty" className="dc-brutal-empty" role="status">
                    {discoveryExhausted ? (
                        <DiscoveryListFooter mode="cooldown" variant="reels" />
                    ) : (
                        <div className="dc-brutal-empty__card">
                            <span className="dc-brutal-empty__icon" aria-hidden="true">
                                <IconSearch width={28} height={28} />
                            </span>
                            <h2 className="dc-brutal-empty__title">هنوز کسی اینجا نیست</h2>
                            <p className="dc-brutal-empty__desc">
                                آدم‌های جدید مدام میان. بکش پایین برای تازه‌سازی.
                            </p>
                            <button
                                type="button"
                                className="dc-brutal-empty__cta"
                                onClick={onRefresh}
                            >
                                تازه‌سازی
                            </button>
                        </div>
                    )}
                </div>
            ) : (
                <div className="dc-brutal-stage">
                    {onEndSlide ? (
                        <div className="dc-brutal-end" role="status" aria-label="پایان کشف">
                            <DiscoveryListFooter mode="cooldown" variant="reels" />
                        </div>
                    ) : (
                        <div className={`dc-brutal-stack${isExiting ? ' is-exiting' : ''}`}>
                            {peek2User ? (
                                <PeekCard
                                    key={`peek2-${peek2User.user_id}`}
                                    user={peek2User}
                                    color={peek2Color}
                                    offset={2}
                                    promoting={isExiting}
                                />
                            ) : canLoadMore ? (
                                <div
                                    className="dc-brutal-card dc-brutal-card--peek dc-brutal-card--peek-2"
                                    style={{ background: peek2Color }}
                                    aria-hidden="true"
                                />
                            ) : null}
                            {peek1User ? (
                                <PeekCard
                                    key={`peek1-${peek1User.user_id}`}
                                    user={peek1User}
                                    color={peek1Color}
                                    offset={1}
                                    promoting={isExiting}
                                />
                            ) : (canLoadMore || hasEndSlide) ? (
                                <div
                                    className="dc-brutal-card dc-brutal-card--peek dc-brutal-card--peek-1"
                                    style={{ background: peek1Color }}
                                    aria-hidden="true"
                                />
                            ) : null}
                            {currentUser ? (
                                <BrutalCardFace
                                    key={currentUser.user_id}
                                    user={currentUser}
                                    color={frontColor}
                                    dragX={dragX}
                                    dragging={dragging}
                                    exiting={isExiting}
                                    exitDir={exiting?.dir ?? 0}
                                    likeBurstId={likeBurstId}
                                    onOpenProfile={onOpenProfile}
                                    onPass={handlePass}
                                    onLike={handleLike}
                                    onMessage={handleMessage}
                                />
                            ) : null}
                        </div>
                    )}
                </div>
            )}

            {showNearEndLoading ? (
                <div className="dc-loading-pill" role="status" aria-live="polite">
                    <span className="spinner spinner--sm" aria-hidden="true" />
                    <span>در حال بارگذاری…</span>
                </div>
            ) : null}
        </div>
    );

    return (
        <>
            {createPortal(viewport, document.body)}
            <DiscoveryFilterSheet />
        </>
    );
}
