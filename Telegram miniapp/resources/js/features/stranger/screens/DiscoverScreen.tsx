import { useEffect, useRef, useState } from 'react';
import type { UserListItem } from '@/platform/api/types';
import { beginLikeFlow } from '@/features/stranger/controllers/likesController';
import { openProfile } from '@/features/stranger/controllers/profileController';
import {
    ensureDiscoveryListForResume,
    loadUsersPage,
    msUntilDiscoveryPeriodEnds,
    requestLoadMoreUsers,
} from '@/features/stranger/controllers/usersController';
import {
    clearDiscoveryResumePosition,
    syncDiscoveryResumeExpiresAt,
} from '@/features/stranger/helpers/gridDiscoveryScroll';
import { CardDiscoverySkeleton } from '@/components/ui/Skeleton';
import { useStrangerStore } from '../state/strangerStore';
import { CardDiscovery } from '../components/CardDiscovery';

export function DiscoverScreen() {
    const discoverActive = useStrangerStore((s) => s.activeBottomTab === 'discover');
    const users = useStrangerStore((s) => s.users);
    const usersCurrentPage = useStrangerStore((s) => s.usersCurrentPage);
    const usersLastPage = useStrangerStore((s) => s.usersLastPage);
    const usersLoading = useStrangerStore((s) => s.usersLoading);
    const discoveryExpiresAt = useStrangerStore((s) => s.discoveryExpiresAt);
    const discoveryDeckEpoch = useStrangerStore((s) => s.discoveryDeckEpoch);
    const discoveryExhausted = useStrangerStore((s) => s.discoveryExhausted);
    const showToast = useStrangerStore((s) => s.showToast);
    const [resumeReady, setResumeReady] = useState(false);
    /** Bumps when per-user cooldown ends so CardDiscovery remounts at index 0. */
    const [periodEpoch, setPeriodEpoch] = useState(0);
    const periodTimerRef = useRef<number | null>(null);

    useEffect(() => {
        if (!discoverActive) {
            setResumeReady(false);
            return undefined;
        }

        let cancelled = false;
        setResumeReady(false);

        void ensureDiscoveryListForResume()
            .catch((err) => {
                useStrangerStore.getState().showToast(
                    err instanceof Error ? err.message : 'Something went wrong',
                    'error',
                );
            })
            .finally(() => {
                if (!cancelled) {
                    setResumeReady(true);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [discoverActive, periodEpoch]);

    // When per-user cooldown `expires_at` elapses, clear resume and fetch a new feed (contract 8.0.0).
    // Active feed has expires_at null — no auto-refresh timer.
    useEffect(() => {
        if (!discoverActive) {
            return undefined;
        }

        if (periodTimerRef.current != null) {
            window.clearTimeout(periodTimerRef.current);
            periodTimerRef.current = null;
        }

        const ms = msUntilDiscoveryPeriodEnds();
        if (ms == null) {
            return undefined;
        }

        // setTimeout is fine for Core TTLs (minutes–hours); clamp to avoid 32-bit overflow.
        const delay = Math.min(ms + 250, 2_147_483_647);
        periodTimerRef.current = window.setTimeout(() => {
            periodTimerRef.current = null;
            clearDiscoveryResumePosition();
            useStrangerStore.getState().setDiscoveryExhausted(false);
            void loadUsersPage(false)
                .then(() => {
                    syncDiscoveryResumeExpiresAt(
                        useStrangerStore.getState().discoveryExpiresAt,
                    );
                    setPeriodEpoch((n) => n + 1);
                })
                .catch((err) => {
                    useStrangerStore.getState().showToast(
                        err instanceof Error ? err.message : 'Something went wrong',
                        'error',
                    );
                });
        }, delay);

        return () => {
            if (periodTimerRef.current != null) {
                window.clearTimeout(periodTimerRef.current);
                periodTimerRef.current = null;
            }
        };
    }, [discoverActive, discoveryExpiresAt]);

    const onError = (err: unknown) => {
        showToast(err instanceof Error ? err.message : 'Something went wrong', 'error');
    };

    const openProfileHandler = (userId: number) => {
        openProfile(userId, { source: 'discovery' }).catch(onError);
    };

    const onLike = (user: UserListItem) => {
        beginLikeFlow(user.user_id).catch(onError);
    };

    const canLoadMore = usersCurrentPage < usersLastPage;
    // Tab stays mounted under other screens; only show the body-portaled skeleton
    // while discovery is the visible surface (otherwise it covers the whole app).
    // Exhausted cooldown is a real empty state — do not keep the skeleton up.
    const showLoadingSkeleton =
        discoverActive
        && (!resumeReady || (usersLoading && users.length === 0 && !discoveryExhausted));

    return (
        <section id="screen-users" className="screen active">
            <div id="home-panel-users" className="home-list-panel">
                {showLoadingSkeleton ? (
                    <CardDiscoverySkeleton />
                ) : (
                    <CardDiscovery
                        key={`discovery-period-${periodEpoch}-${discoveryDeckEpoch}`}
                        users={users}
                        onOpenProfile={openProfileHandler}
                        onLike={onLike}
                        onLoadMore={() => requestLoadMoreUsers().catch(onError)}
                        onRefresh={() => loadUsersPage(false).catch(onError)}
                        canLoadMore={canLoadMore}
                    />
                )}
            </div>
        </section>
    );
}
