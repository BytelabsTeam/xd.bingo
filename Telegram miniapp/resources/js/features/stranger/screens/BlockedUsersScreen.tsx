import { loadBlockedPage, unblockUser } from '@/features/stranger/controllers/profileController';
import { useStrangerStore } from '../state/strangerStore';
import { BlockedUserCard } from '../components/BlockedUserCard';
import { EmptyState } from '@/components/ui/EmptyState';
import { IconBlock } from '@/components/ui/AppIcon';
import { BlockedUsersSkeleton } from '@/components/ui/Skeleton';

export function BlockedUsersScreen() {
    const blocked = useStrangerStore((s) => s.blocked);
    const blockedCurrentPage = useStrangerStore((s) => s.blockedCurrentPage);
    const blockedLastPage = useStrangerStore((s) => s.blockedLastPage);
    const blockedLoading = useStrangerStore((s) => s.blockedLoading);
    const showToast = useStrangerStore((s) => s.showToast);

    const onError = (err: unknown) => {
        showToast(err instanceof Error ? err.message : 'خطا', 'error');
    };

    return (
        <section id="screen-blocked" className="screen active">
            {blockedLoading && blocked.length === 0 ? (
                <BlockedUsersSkeleton count={5} />
            ) : (
                <div id="blocked-list" className="users-list" role="list">
                    {blocked.map((item) => (
                        <BlockedUserCard
                            key={item.user_id}
                            item={item}
                            onUnblock={(userId) => unblockUser(userId).catch(onError)}
                        />
                    ))}
                </div>
            )}
            {blocked.length === 0 && !blockedLoading && (
                <EmptyState
                    id="blocked-empty"
                    icon={<IconBlock width={72} height={72} />}
                    title="لیست مسدودها خالی است"
                    description="هنوز کسی را مسدود نکرده‌اید."
                />
            )}
            {blockedCurrentPage < blockedLastPage && (
                <div id="blocked-load-more" className="users-load-more">
                    <button
                        type="button"
                        className="btn btn-ghost btn-block"
                        id="btn-blocked-load-more"
                        onClick={() => loadBlockedPage(true).catch(onError)}
                    >
                        بارگذاری بیشتر
                    </button>
                </div>
            )}
        </section>
    );
}
