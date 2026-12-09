import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { cn, formatDateTime } from '@/lib/utils';
import { notificationRoute } from '@/lib/notification-navigation';
import type { MemberNotification } from '@/types/api';

interface NotificationItemProps {
    notification: MemberNotification;
    locale: string;
    onMarkRead: (id: number) => void;
}

export function NotificationItem({ notification, locale, onMarkRead }: NotificationItemProps) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const isUnread = !notification.read_at;

    const handleClick = () => {
        if (isUnread) onMarkRead(notification.id);
        const route = notificationRoute(notification.event_type, notification.payload);
        if (route) navigate(route);
    };

    return (
        <button
            type="button"
            onClick={handleClick}
            className={cn(
                'w-full rounded-xl border p-4 text-start transition-colors',
                isUnread
                    ? 'border-brand/30 bg-brand/5 hover:bg-brand/10'
                    : 'border-border bg-card hover:bg-muted/50',
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium">
                    {t(`notifications.events.${notification.event_type}`)}
                </p>
                {isUnread && <span className="h-2 w-2 shrink-0 rounded-full bg-brand" />}
            </div>
            {notification.created_at && (
                <p className="mt-1 text-xs text-muted-foreground">
                    {formatDateTime(notification.created_at, locale)}
                </p>
            )}
        </button>
    );
}
