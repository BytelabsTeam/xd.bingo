import type { UserListItem } from '@/platform/api/types';
import { getDefaultAvatarUrl } from '../helpers';

interface BlockedUserCardProps {
    item: UserListItem;
    onUnblock: (userId: number) => void;
}

export function BlockedUserCard({ item, onUnblock }: BlockedUserCardProps) {
    const defaultAvatar = getDefaultAvatarUrl(item.gender);
    const metaParts: string[] = [];
    if (item.gender_label) {
        metaParts.push(item.gender_label);
    }
    if (item.age != null) {
        metaParts.push(`${item.age} سال`);
    }

    return (
        <div className="blocked-user-card" role="listitem">
            <img
                className="blocked-user-card-avatar"
                src={item.avatar_url || defaultAvatar}
                alt={item.display_name || 'کاربر'}
            />
            <div className="blocked-user-card-info">
                <p className="blocked-user-card-name">{item.display_name || 'کاربر'}</p>
                <p className="blocked-user-card-meta">
                    {metaParts.join(' · ') || 'کاربر مسدود شده'}
                </p>
            </div>
            <button
                type="button"
                className="blocked-user-card-unblock"
                onClick={() => onUnblock(item.user_id)}
            >
                رفع مسدودیت
            </button>
        </div>
    );
}
