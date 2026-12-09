import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { UserListItem } from '@/platform/api/types';
import { IconChat, IconDiscover, IconThumbsUp } from '@/components/ui/AppIcon';
import { EmptyState } from '@/components/ui/EmptyState';
import { chatThreadPath } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import { openDirectMessageModal } from '../controllers/directMessageController';
import { restoreGridDiscoveryScroll, saveDiscoveryScrollIfActive, saveGridDiscoveryScroll } from '../helpers/gridDiscoveryScroll';
import { BoostPromoCard } from './BoostPromoCard';
import { DiscoveryListFooter } from './DiscoveryListFooter';
import { DiscoveryProfilePhotos } from './DiscoveryProfilePhotos';
import { VerifiedBadge } from './VerifiedBadge';
import { FirstChatBadge, shouldShowFirstChatBadge } from './FirstChatBadge';
import { PresenceIndicator } from './PresenceIndicator';
import { useStrangerStore } from '../state/strangerStore';

function ChatActionSpinner() {
    return <span className="gd-card-btn-spinner" aria-hidden="true" />;
}

interface GridDiscoveryProps {
    users: UserListItem[];
    onOpenProfile: (userId: number) => void;
    onLike: (item: UserListItem) => void;
    onLoadMore: () => void;
    onRefresh: () => void;
    canLoadMore: boolean;
}

interface GridCardProps {
    item: UserListItem;
    onOpenProfile: (userId: number) => void;
    onLike: (item: UserListItem) => void;
}

function GridCard({ item, onOpenProfile, onLike }: GridCardProps) {
    const likeBusy = useStrangerStore((s) => Boolean(s.likeBusyByUserId[item.user_id]));
    const alreadyLiked = useStrangerStore((s) => Boolean(s.likeStatusByUserId[item.user_id]));
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const [photoIdx, setPhotoIdx] = useState(0);
    const blockCardClickRef = useRef(false);
    const isFemale = item.gender === 'female';

    return (
        <div
            className="gd-card"
            role="listitem"
            onClick={() => {
                if (blockCardClickRef.current) {
                    blockCardClickRef.current = false;
                    return;
                }
                onOpenProfile(item.user_id);
            }}
        >
            <div className="gd-card-photo">
                <DiscoveryProfilePhotos
                    user={item}
                    variant="grid"
                    index={photoIdx}
                    onIndexChange={setPhotoIdx}
                    onDragEnd={() => {
                        blockCardClickRef.current = true;
                    }}
                />
                <div className="gd-card-grad" />

                <PresenceIndicator
                    presence={item.presence}
                    variant="corner"
                    className="gd-card-presence"
                />

                <div
                    className={`gd-card-gender ${isFemale ? 'gd-card-gender--f' : 'gd-card-gender--m'}`}
                    aria-hidden="true"
                >
                    <span className="gd-card-gender__symbol">{isFemale ? '♀' : '♂'}</span>
                </div>

                <div className="gd-card-info">
                    <div className="gd-card-name-row">
                        <span className="gd-card-name">{item.display_name || 'کاربر'}</span>
                        {item.is_verified && (
                            <VerifiedBadge className="verified-badge gd-card-check" />
                        )}
                        {shouldShowFirstChatBadge(item, {
                            isActiveChatPartner: item.is_active_chat_partner,
                        }) && (
                            <FirstChatBadge className="first-chat-badge gd-card-first-chat" />
                        )}
                    </div>
                    <div className="gd-card-meta">
                        {item.province && <span>{item.province.name_fa}</span>}
                        {item.age != null && <span>·&nbsp;{item.age} ساله</span>}
                    </div>
                </div>
            </div>

            <div className="gd-card-actions" onClick={(e) => e.stopPropagation()}>
                {likesEnabled ? (
                    <button
                        type="button"
                        className={`gd-card-btn gd-card-btn--icon gd-card-btn--like${alreadyLiked ? ' gd-card-btn--like-done' : ''}`}
                        disabled={likeBusy || alreadyLiked}
                        aria-label={alreadyLiked ? 'لایک شده' : 'لایک'}
                        onClick={(e) => {
                            e.stopPropagation();
                            if (!alreadyLiked) {
                                onLike(item);
                            }
                        }}
                    >
                        {likeBusy ? (
                            <ChatActionSpinner />
                        ) : (
                            <IconThumbsUp filled={alreadyLiked} width={18} height={18} aria-hidden="true" />
                        )}
                    </button>
                ) : null}
                {item.is_active_chat_partner ? (
                    <button
                        type="button"
                        className="gd-card-btn gd-card-btn--open-chat"
                        onClick={(e) => {
                            e.stopPropagation();
                            if (item.chat_session_id) {
                                saveDiscoveryScrollIfActive();
                                navigateTo(chatThreadPath(item.chat_session_id));
                            } else {
                                onOpenProfile(item.user_id);
                            }
                        }}
                    >
                        باز کردن گفتگو
                    </button>
                ) : (
                    <button
                        type="button"
                        className="gd-card-btn gd-card-btn--icon gd-card-btn--direct"
                        aria-label="پیام مستقیم"
                        onClick={(e) => {
                            e.stopPropagation();
                            openDirectMessageModal({
                                userId: item.user_id,
                                displayName: item.display_name || 'کاربر',
                                isVerified: Boolean(item.is_verified),
                            });
                        }}
                    >
                        <IconChat width={18} height={18} aria-hidden="true" />
                    </button>
                )}
            </div>
        </div>
    );
}

export function GridDiscovery({
    users,
    onOpenProfile,
    onLike,
    onLoadMore,
    onRefresh,
    canLoadMore,
}: GridDiscoveryProps) {
    const discoveryActive = useStrangerStore(
        (s) => s.currentScreen === 'users' && s.activeBottomTab === 'discover',
    );
    const usersLoading = useStrangerStore((s) => s.usersLoading);
    const loadMoreSentinelRef = useRef<HTMLDivElement>(null);
    const onLoadMoreRef = useRef(onLoadMore);

    useEffect(() => {
        onLoadMoreRef.current = onLoadMore;
    }, [onLoadMore]);

    // Restore scroll when returning to discovery or after list pages finish loading.
    useLayoutEffect(() => {
        if (discoveryActive) {
            restoreGridDiscoveryScroll();
        }
    }, [discoveryActive, users.length]);

    // Persist grid scroll while browsing (rAF — no debounce that can miss a fast close).
    useEffect(() => {
        if (!discoveryActive) {
            return undefined;
        }

        const scroller = document.querySelector('.app-shell__content');
        if (!scroller) {
            return undefined;
        }

        let rafId = 0;
        const onScroll = () => {
            if (rafId) {
                cancelAnimationFrame(rafId);
            }
            rafId = requestAnimationFrame(() => {
                rafId = 0;
                saveGridDiscoveryScroll();
            });
        };

        scroller.addEventListener('scroll', onScroll, { passive: true });
        return () => {
            scroller.removeEventListener('scroll', onScroll);
            if (rafId) {
                cancelAnimationFrame(rafId);
            }
        };
    }, [discoveryActive]);

    const autoLoadNextPage = canLoadMore && !usersLoading;

    useEffect(() => {
        if (!autoLoadNextPage) {
            return undefined;
        }

        const el = loadMoreSentinelRef.current;
        if (!el) {
            return undefined;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (!entries[0]?.isIntersecting) {
                    return;
                }
                const state = useStrangerStore.getState();
                if (state.usersLoading || state.usersCurrentPage >= state.usersLastPage) {
                    return;
                }
                onLoadMoreRef.current();
            },
            { root: null, rootMargin: '200px', threshold: 0 },
        );

        observer.observe(el);
        return () => observer.disconnect();
    }, [autoLoadNextPage, users.length]);

    if (users.length === 0) {
        return (
            <div className="gd-wrap">
                <EmptyState
                    id="discover-empty"
                    className="empty-state--fill"
                    icon={<IconDiscover />}
                    title="فعلاً اینجا خلوته"
                    description="هر لحظه ممکنه آدم‌های تازه به جمع اضافه بشن. چند لحظه دیگه یه بار دیگه سر بزن تا هم‌صحبت‌های جدید رو ببینی."
                    action={{ label: 'دوباره بگرد', onClick: onRefresh }}
                />
            </div>
        );
    }

    const showPageLoader = canLoadMore && usersLoading;
    const showEndCta = !canLoadMore && !usersLoading;

    return (
        <div className="gd-wrap">
            <BoostPromoCard />
            <div className="gd-grid" role="list">
                {users.map((item) => (
                    <GridCard
                        key={item.user_id}
                        item={item}
                        onOpenProfile={onOpenProfile}
                        onLike={onLike}
                    />
                ))}
            </div>
            {showPageLoader ? (
                <DiscoveryListFooter mode="loading" variant="grid" />
            ) : null}
            {canLoadMore ? (
                <div ref={loadMoreSentinelRef} className="users-load-more-sentinel" aria-hidden="true" />
            ) : null}
            {showEndCta ? <DiscoveryListFooter mode="end" variant="grid" /> : null}
        </div>
    );
}
