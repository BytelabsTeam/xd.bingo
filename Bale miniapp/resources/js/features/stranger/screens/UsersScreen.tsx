import { beginLikeFlow } from '@/features/stranger/controllers/likesController';
import { openProfile } from '@/features/stranger/controllers/profileController';
import { beginRandomSearchEntryFlow } from '@/features/stranger/controllers/randomSearchController';
import { requestLoadMoreUsers } from '@/features/stranger/controllers/usersController';
import { useStrangerStore } from '../state/strangerStore';
import { UsersToolbar } from '../components/UsersToolbar';
import { CardDiscovery } from '../components/CardDiscovery';
import { GridDiscovery } from '../components/GridDiscovery';
import { CardDiscoverySkeleton, GridDiscoverySkeleton } from '@/components/ui/Skeleton';

export function UsersScreen() {
    const discoveryViewMode = useStrangerStore((s) => s.discoveryViewMode);
    const users = useStrangerStore((s) => s.users);
    const usersCurrentPage = useStrangerStore((s) => s.usersCurrentPage);
    const usersLastPage = useStrangerStore((s) => s.usersLastPage);
    const usersLoading = useStrangerStore((s) => s.usersLoading);
    const showToast = useStrangerStore((s) => s.showToast);

    const onError = (err: unknown) => {
        showToast(err instanceof Error ? err.message : 'خطا', 'error');
    };

    const canLoadMoreUsers = usersCurrentPage < usersLastPage;
    const onLike = (user: { user_id: number }) => {
        beginLikeFlow(user.user_id).catch(onError);
    };

    return (
        <section id="screen-users" className="screen active">
            <UsersToolbar />

            <button type="button" className="btn btn-random-search" id="btn-random-search" onClick={beginRandomSearchEntryFlow}>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18"
                     fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"
                     strokeLinejoin="round" aria-hidden="true">
                    <path d="M18 3h3v3"/>
                    <path d="M21 3l-7 7"/>
                    <path d="M18 21h3v-3"/>
                    <path d="M15 15l6 6"/>
                    <path d="M3 3l4.5 4.5M3 21l9-9"/>
                </svg>
                جستجو بر اساس سرنوشت
            </button>

            <div id="home-panel-users" className="home-list-panel">
                {usersLoading && users.length === 0 ? (
                    discoveryViewMode === 'card'
                        ? <CardDiscoverySkeleton />
                        : <GridDiscoverySkeleton />
                ) : discoveryViewMode === 'card' ? (
                    <CardDiscovery
                        users={users}
                        onOpenProfile={(userId) => openProfile(userId, { source: 'discovery' }).catch(onError)}
                        onLike={onLike}
                        onLoadMore={() => requestLoadMoreUsers().catch(onError)}
                        onRefresh={() => undefined}
                        canLoadMore={canLoadMoreUsers}
                    />
                ) : (
                    <GridDiscovery
                        users={users}
                        onOpenProfile={(userId) => openProfile(userId, { source: 'discovery' }).catch(onError)}
                        onLike={onLike}
                        onLoadMore={() => requestLoadMoreUsers().catch(onError)}
                        onRefresh={() => undefined}
                        canLoadMore={canLoadMoreUsers}
                    />
                )}
            </div>
        </section>
    );
}
