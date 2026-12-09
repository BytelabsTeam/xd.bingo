import { Link2, MessageSquare } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';
import type { AnonymousLinkSession } from '@/types/api';

interface AnonymousThreadListProps {
    threads: AnonymousLinkSession[];
    isLoading: boolean;
    emptyTitle: string;
    emptyDescription: string;
    role: 'inbox' | 'outbox';
}

export function AnonymousThreadList({
    threads,
    isLoading,
    emptyTitle,
    emptyDescription,
    role,
}: AnonymousThreadListProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();

    if (isLoading) {
        return (
            <div className="space-y-3">
                {[1, 2, 3].map((i) => (
                    <Skeleton key={i} className="h-20 w-full rounded-xl" />
                ))}
            </div>
        );
    }

    if (threads.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center gap-3 py-12 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-muted">
                    <MessageSquare className="h-7 w-7 text-muted-foreground" />
                </div>
                <p className="font-medium">{emptyTitle}</p>
                <p className="max-w-xs text-sm text-muted-foreground">{emptyDescription}</p>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            {threads.map((thread) => (
                <button
                    key={thread.id}
                    type="button"
                    onClick={() => navigate(`/anonymous-link/thread/${thread.id}`, { state: { role } })}
                    className="w-full text-start"
                >
                    <Card className="transition-shadow hover:shadow-md">
                        <CardContent className="flex items-center gap-4 p-4">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-brand/10">
                                <Link2 className="h-5 w-5 text-brand" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-semibold">
                                    {thread.anonymous_alias ?? t('anonymousLink.anonymousSender')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {thread.last_message_at
                                        ? formatDateTime(thread.last_message_at, locale)
                                        : t('anonymousLink.noMessages')}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </button>
            ))}
        </div>
    );
}
