import type { MouseEvent } from 'react';
import type { UserListItem } from '@/platform/api/types';
import { genderClass, getDefaultAvatarUrl } from '../helpers';
import { VerifiedBadge } from './VerifiedBadge';

interface UserCardBodyProps {
    item: Pick<UserListItem, 'display_name' | 'is_verified' | 'gender' | 'gender_label' | 'age' | 'province' | 'city' | 'is_complete' | 'status_label'>;
    onClick?: () => void;
    className?: string;
}

export function UserCardBody({ item, onClick, className = 'user-card-main' }: UserCardBodyProps) {
    return (
        <div className={`user-card-body ${className}`.trim()} onClick={onClick} role="presentation">
            <div className="user-card-name-row">
                <span className="user-card-name">{item.display_name || 'کاربر'}</span>
                {item.is_verified && (
                    <span className="verified-badge-wrap">
                        <VerifiedBadge />
                    </span>
                )}
            </div>
            <div className="user-card-meta">
                {item.gender_label && (
                    <span className={genderClass(item.gender)}>{item.gender_label}</span>
                )}
                {item.age != null && (
                    <span className="user-card-meta-item">{item.age} ساله</span>
                )}
                {item.province && item.city ? (
                    <span className="user-card-meta-item user-card-place">
                        {item.province.name_fa} · {item.city.name_fa}
                    </span>
                ) : !item.is_complete ? (
                    <span className="user-card-meta-item user-card-incomplete-tag">پروفایل ناقص</span>
                ) : null}
                {item.status_label && (
                    <span className="user-card-status-pill">{item.status_label}</span>
                )}
            </div>
        </div>
    );
}

function browseActionLabel(item: UserListItem): string {
    if (item.is_active_chat_partner) {
        return 'باز کردن گفتگو';
    }
    const chatRequest = item.chat_request || null;
    if (!chatRequest) {
        return 'شروع چت';
    }
    if (chatRequest.status === 'waiting') {
        return chatRequest.can_cancel ? 'لغو صف' : 'در صف اتصال';
    }
    if (chatRequest.direction === 'outgoing' && chatRequest.is_actionable) {
        return 'لغو درخواست';
    }
    if (chatRequest.direction === 'incoming' && chatRequest.is_actionable) {
        return 'پاسخ';
    }
    return chatRequest.status_label || 'درخواست';
}

interface UserCardProps {
    item: UserListItem;
    onOpenProfile: (userId: number) => void;
    onActionClick: (item: UserListItem) => void;
    onCancelRequest: (requestId: number) => void;
}

export function UserCard({ item, onOpenProfile, onActionClick, onCancelRequest }: UserCardProps) {
    const chatRequest = item.chat_request || null;
    const defaultAvatar = getDefaultAvatarUrl(item.gender);

    const handleActionClick = (e: MouseEvent) => {
        e.stopPropagation();
        if (item.is_active_chat_partner) {
            onActionClick(item);
            return;
        }
        if (chatRequest && chatRequest.status === 'waiting' && chatRequest.can_cancel) {
            onCancelRequest(chatRequest.id);
            return;
        }
        if (chatRequest && chatRequest.direction === 'outgoing' && chatRequest.is_actionable) {
            onCancelRequest(chatRequest.id);
            return;
        }
        if (chatRequest && chatRequest.direction === 'incoming' && chatRequest.is_actionable) {
            onOpenProfile(item.user_id);
            return;
        }
        if (!chatRequest) {
            onActionClick(item);
        }
    };

    let actionClass = 'user-card-action';
    if (item.is_active_chat_partner) {
        actionClass += ' active-chat';
    } else if (chatRequest && chatRequest.can_cancel) {
        actionClass += ' cancelable';
    } else if (chatRequest && chatRequest.direction === 'incoming' && chatRequest.is_actionable) {
        actionClass += ' view-profile';
    } else if (chatRequest && !chatRequest.is_actionable && chatRequest.status !== 'waiting') {
        actionClass += ' pending';
    } else if (chatRequest && chatRequest.status === 'waiting') {
        actionClass += ' waiting';
    }

    const avatarClass = [
        'user-card-avatar',
        item.gender === 'female' ? 'user-card-avatar-female' : '',
        item.gender === 'male' ? 'user-card-avatar-male' : '',
    ].filter(Boolean).join(' ');

    return (
        <div className="user-card" role="listitem">
            <div className="user-card-action-wrap">
                <button
                    type="button"
                    className={actionClass}
                    disabled={
                        (Boolean(chatRequest && chatRequest.status === 'waiting') && !chatRequest?.can_cancel)
                        || (Boolean(chatRequest) && !chatRequest?.is_actionable && chatRequest?.status !== 'waiting' && !chatRequest?.can_cancel && !item.is_active_chat_partner)
                    }
                    onClick={handleActionClick}
                >
                    {browseActionLabel(item)}
                </button>
            </div>
            <UserCardBody item={item} onClick={() => onOpenProfile(item.user_id)} />
            <div className={avatarClass} onClick={() => onOpenProfile(item.user_id)} role="presentation">
                <img src={item.avatar_url || defaultAvatar} alt={item.display_name || 'کاربر'} />
            </div>
        </div>
    );
}
