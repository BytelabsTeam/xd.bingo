import { Headphones } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { supportApi } from '@/api/support';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';

export function SupportInboxPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { locale } = useLocale();

    const { data, isLoading } = useQuery({
        queryKey: ['support-sessions'],
        queryFn: () => supportApi.listSessions({ per_page: 50 }),
    });

    const items = data?.data ?? [];

    return (
        <PageTransition>
            <TopBar title={t('support.inboxTitle')} />

            <PageScroll className="flex flex-col gap-3 p-4">
                {isLoading ? (
                    <div className="space-y-3">
                        <Skeleton className="h-16 w-full" />
                        <Skeleton className="h-16 w-full" />
                    </div>
                ) : items.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        {t('support.inboxEmpty')}
                    </p>
                ) : (
                    items.map((item) => (
                        <button
                            key={item.session_id}
                            type="button"
                            className="text-start"
                            onClick={() => navigate(`/chat/${item.session_id}`)}
                        >
                            <Card className="transition-shadow hover:shadow-md">
                                <CardContent className="flex items-center gap-4 p-4">
                                    <div className="flex h-11 w-11 items-center justify-center rounded-full bg-brand/10">
                                        <Headphones className="h-5 w-5 text-brand" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="truncate font-semibold">
                                                {item.member?.display_name ?? t('support.unknownMember')}
                                            </p>
                                            {item.unread_count > 0 && (
                                                <span className="rounded-full bg-brand px-2 py-0.5 text-xs font-medium text-brand-foreground">
                                                    {item.unread_count}
                                                </span>
                                            )}
                                        </div>
                                        <p className="truncate text-sm text-muted-foreground">
                                            {item.last_message_preview ?? t('support.noPreview')}
                                        </p>
                                        {item.last_message_at && (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {formatDateTime(item.last_message_at, locale)}
                                            </p>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        </button>
                    ))
                )}
            </PageScroll>
        </PageTransition>
    );
}
