import { IconThumbsUp } from '@/components/ui/AppIcon';
import { openLikesScreen } from '@/features/stranger/controllers/likesController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

function useLockedInboxCount(): number {
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const profileViewsEnabled = useStrangerStore((s) => s.profileViewsEnabled);
    const likesLocked = useStrangerStore((s) => s.likesMeta?.received_locked_count ?? 0);
    const viewsLocked = useStrangerStore((s) => s.profileViewsMeta?.received_locked_count ?? 0);
    return (likesEnabled ? likesLocked : 0) + (profileViewsEnabled ? viewsLocked : 0);
}

export function LikesReceivedBadge({ className = '' }: { className?: string }) {
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const profileViewsEnabled = useStrangerStore((s) => s.profileViewsEnabled);
    const count = useLockedInboxCount();

    if ((!likesEnabled && !profileViewsEnabled) || count <= 0) {
        return null;
    }

    const label = count > 99 ? '۹۹+' : count.toLocaleString('fa-IR');

    return (
        <span
            className={`likes-received-badge${className ? ` ${className}` : ''}`}
            aria-label={`${count.toLocaleString('fa-IR')} مورد قفل‌شده`}
        >
            <span className="likes-received-badge__value" aria-hidden="true">{label}</span>
        </span>
    );
}

export function LikesInboxHubCard() {
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const profileViewsEnabled = useStrangerStore((s) => s.profileViewsEnabled);
    const likesVisible = useStrangerStore((s) => s.likesReceivedCount);
    const viewsVisible = useStrangerStore((s) => s.profileViewsReceivedCount);
    const lockedCount = useLockedInboxCount();

    if (!likesEnabled && !profileViewsEnabled) {
        return null;
    }

    const visibleCount = (likesEnabled ? likesVisible : 0) + (profileViewsEnabled ? viewsVisible : 0);
    const title = visibleCount > 0
        ? `${visibleCount.toLocaleString('fa-IR')} نفر بهت توجه کردن`
        : likesEnabled
            ? 'هیچکس هنوز لایکت نکرده'
            : 'هنوز بازدیدی نداری';
    const subtitle = lockedCount > 0
        ? 'ببین کیه'
        : visibleCount > 0
            ? 'همه رو دیدی'
            : profileViewsEnabled && likesEnabled
                ? 'لایک‌ها و بازدیدها اینجا میان'
                : likesEnabled
                    ? 'وقتی کسی لایکت کنه اینجا می‌بینی'
                    : 'وقتی کسی پروفایلت رو ببینه اینجا می‌بینی';

    return (
        <button
            type="button"
            className="likes-inbox-hub"
            onClick={() => openLikesScreen()}
            aria-label={title}
        >
            <span className="likes-inbox-hub__avatar" aria-hidden="true">
                <IconThumbsUp filled width={26} height={26} />
            </span>
            <span className="likes-inbox-hub__body">
                <span className="likes-inbox-hub__title">{title}</span>
                <span className="likes-inbox-hub__subtitle">{subtitle}</span>
            </span>
            {lockedCount > 0 ? (
                <span className="likes-inbox-hub__count" aria-hidden="true">
                    {lockedCount > 99 ? '۹۹+' : lockedCount.toLocaleString('fa-IR')}
                </span>
            ) : null}
        </button>
    );
}
