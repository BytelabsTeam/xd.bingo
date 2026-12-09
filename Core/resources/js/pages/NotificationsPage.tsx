import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { notificationsApi } from '@/api/notifications';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { NotificationItem } from '@/components/notifications/NotificationItem';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';

export function NotificationsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const queryClient = useQueryClient();

    const { data, isLoading, isError, refetch, isFetching } = useQuery({
        queryKey: ['notifications'],
        queryFn: () => notificationsApi.list(1, 50),
    });

    const handleMarkRead = async (id: number) => {
        await notificationsApi.markRead(id);
        void queryClient.invalidateQueries({ queryKey: ['notifications'] });
        void queryClient.invalidateQueries({ queryKey: ['notifications', 'unread-count'] });
    };

    const notifications = data?.data ?? [];

    return (
        <PageTransition>
            <TopBar
                title={t('notifications.title')}
                trailing={
                    <Button variant="ghost" size="sm" onClick={() => void refetch()} disabled={isFetching}>
                        {isFetching ? <Loader2 className="h-4 w-4 animate-spin" /> : t('common.refresh')}
                    </Button>
                }
            />

            <PageScroll className="flex flex-col gap-3 p-6">
                {isLoading ? (
                    <div className="space-y-3">
                        {[1, 2, 3].map((i) => (
                            <Skeleton key={i} className="h-20 w-full rounded-xl" />
                        ))}
                    </div>
                ) : isError ? (
                    <p className="text-sm text-destructive">{t('common.error')}</p>
                ) : notifications.length === 0 ? (
                    <div className="flex flex-1 flex-col items-center justify-center py-12 text-center">
                        <p className="font-medium">{t('notifications.empty')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">{t('notifications.emptyDesc')}</p>
                    </div>
                ) : (
                    notifications.map((notification) => (
                        <NotificationItem
                            key={notification.id}
                            notification={notification}
                            locale={locale}
                            onMarkRead={(id) => void handleMarkRead(id)}
                        />
                    ))
                )}
            </PageScroll>
        </PageTransition>
    );
}
