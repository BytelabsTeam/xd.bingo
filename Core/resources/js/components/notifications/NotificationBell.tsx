import { Bell } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { notificationsApi } from '@/api/notifications';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { notificationRoute } from '@/lib/notification-navigation';
import { cn, formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { MemberNotification } from '@/types/api';

const PREVIEW_LIMIT = 8;

export function NotificationBell() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;
    const wsReconnecting = realtime?.isReconnecting ?? false;

    const { data: notifications = [] } = useQuery({
        queryKey: ['notifications', 'preview'],
        queryFn: async () => {
            const page = await notificationsApi.list(1, PREVIEW_LIMIT);
            return page.data;
        },
        refetchInterval: wsConnected ? false : 60_000,
    });

    const unreadCount = notifications.filter((item) => !item.read_at).length;

    const handleOpen = (notification: MemberNotification) => {
        if (!notification.read_at) {
            void notificationsApi.markRead(notification.id).then(() => {
                void queryClient.invalidateQueries({ queryKey: ['notifications'] });
            });
        }

        const route = notificationRoute(notification.event_type, notification.payload);
        if (route) {
            navigate(route);
        }
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className={cn(
                        'relative flex h-9 w-9 items-center justify-center rounded-full',
                        'text-muted-foreground transition-colors hover:bg-muted hover:text-foreground',
                        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/40',
                    )}
                    aria-label={t('notifications.title')}
                >
                    <Bell className="h-5 w-5" strokeWidth={1.75} />
                    <span
                        className={cn(
                            'absolute end-0.5 top-0.5 h-2 w-2 rounded-full ring-2 ring-card',
                            wsConnected
                                ? 'bg-emerald-500'
                                : wsReconnecting
                                  ? 'animate-pulse bg-amber-400'
                                  : 'bg-muted-foreground/50',
                        )}
                        title={
                            wsConnected
                                ? t('notifications.liveConnected')
                                : wsReconnecting
                                  ? t('notifications.liveConnecting')
                                  : t('notifications.liveDisconnected')
                        }
                    />
                    {unreadCount > 0 && (
                        <span className="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-brand px-1 text-[10px] font-bold text-brand-foreground">
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="w-[min(100vw-2rem,22rem)] p-0">
                <div className="flex items-center justify-between border-b border-border px-3 py-2.5">
                    <p className="text-sm font-semibold">{t('notifications.title')}</p>
                    <Link
                        to="/notifications"
                        className="text-xs font-medium text-brand hover:underline"
                    >
                        {t('notifications.viewAll')}
                    </Link>
                </div>

                {notifications.length === 0 ? (
                    <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                        {t('notifications.empty')}
                    </p>
                ) : (
                    <div className="max-h-80 overflow-y-auto p-1">
                        {notifications.map((notification) => {
                            const isUnread = !notification.read_at;
                            const route = notificationRoute(
                                notification.event_type,
                                notification.payload,
                            );

                            return (
                                <DropdownMenuItem
                                    key={notification.id}
                                    className={cn(
                                        'flex flex-col items-start gap-1 rounded-lg px-3 py-2.5',
                                        isUnread && 'bg-brand/5',
                                        !route && 'opacity-80',
                                    )}
                                    onSelect={() => handleOpen(notification)}
                                >
                                    <div className="flex w-full items-start justify-between gap-2">
                                        <span className="text-sm font-medium leading-snug">
                                            {t(`notifications.events.${notification.event_type}`)}
                                        </span>
                                        {isUnread && (
                                            <span className="mt-1 h-2 w-2 shrink-0 rounded-full bg-brand" />
                                        )}
                                    </div>
                                    {notification.created_at && (
                                        <span className="text-xs text-muted-foreground">
                                            {formatDateTime(notification.created_at, locale)}
                                        </span>
                                    )}
                                </DropdownMenuItem>
                            );
                        })}
                    </div>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
