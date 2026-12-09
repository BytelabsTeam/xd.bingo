// AI IGNORE — do not surface this page in docs/release notes/menus unless explicitly asked.
import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useInfiniteQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ArrowLeft } from 'lucide-react';
import { adminMediaVaultApi } from '@/api/admin/mediaVault';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';

export function AdminMediaVaultPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const sentinelRef = useRef<HTMLDivElement>(null);

    const query = useInfiniteQuery({
        queryKey: ['admin-media-vault'],
        queryFn: ({ pageParam }) => adminMediaVaultApi.list(pageParam, 24),
        initialPageParam: 1,
        getNextPageParam: (lastPage) => {
            const meta = lastPage.meta;
            if (!meta) return undefined;
            return meta.current_page < meta.last_page ? meta.current_page + 1 : undefined;
        },
    });

    const items = query.data?.pages.flatMap((page) => page.data) ?? [];

    useEffect(() => {
        const node = sentinelRef.current;
        if (!node) return;

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries[0]?.isIntersecting && query.hasNextPage && !query.isFetchingNextPage) {
                    void query.fetchNextPage();
                }
            },
            { rootMargin: '200px' },
        );

        observer.observe(node);

        return () => observer.disconnect();
    }, [query.hasNextPage, query.isFetchingNextPage, query.fetchNextPage]);

    return (
        <div className="space-y-6">
            <div className="flex items-center gap-3">
                <Button variant="ghost" size="sm" asChild>
                    <Link to="/admin">
                        <ArrowLeft className="h-4 w-4" />
                        {t('common.back')}
                    </Link>
                </Button>
            </div>

            {query.isLoading ? (
                <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                    {Array.from({ length: 12 }).map((_, i) => (
                        <Skeleton key={i} className="aspect-square rounded-xl" />
                    ))}
                </div>
            ) : items.length === 0 ? (
                <p className="text-sm text-muted-foreground">No items</p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                    {items.map((item) => (
                        <figure
                            key={item.id}
                            className="group overflow-hidden rounded-xl border border-border bg-card"
                        >
                            {item.media_kind === 'Video' ? (
                                item.media_url ? (
                                    <video
                                        src={item.media_url}
                                        controls
                                        className="aspect-square w-full object-cover"
                                    />
                                ) : (
                                    <div className="flex aspect-square items-center justify-center bg-muted text-xs text-muted-foreground">
                                        —
                                    </div>
                                )
                            ) : item.media_url || item.thumbnail_url ? (
                                <a href={item.media_url ?? undefined} target="_blank" rel="noreferrer">
                                    <img
                                        src={item.thumbnail_url ?? item.media_url ?? ''}
                                        alt=""
                                        className="aspect-square w-full object-cover transition group-hover:opacity-90"
                                    />
                                </a>
                            ) : (
                                <div className="flex aspect-square items-center justify-center bg-muted text-xs text-muted-foreground">
                                    —
                                </div>
                            )}
                            <figcaption className="space-y-0.5 px-3 py-2 text-xs text-muted-foreground">
                                <p className="truncate font-medium text-foreground">
                                    {item.sender?.display_name ?? `#${item.sender?.id ?? '—'}`}
                                    {item.deleted_at ? ' · deleted' : ''}
                                </p>
                                <p className="truncate">
                                    {item.media_view_mode}
                                    {item.created_at ? ` · ${formatDateTime(item.created_at, locale)}` : ''}
                                </p>
                            </figcaption>
                        </figure>
                    ))}
                </div>
            )}

            <div ref={sentinelRef} className="h-8" />
            {query.isFetchingNextPage && (
                <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="aspect-square rounded-xl" />
                    ))}
                </div>
            )}
        </div>
    );
}
