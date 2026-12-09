import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { EyeOff, Ban, X } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { AdminMemberReviewItem } from '@/types/admin';
import type { Gender } from '@/types/api';

export function AdminMemberReviewPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const sentinelRef = useRef<HTMLDivElement>(null);
    const [pendingHideId, setPendingHideId] = useState<number | null>(null);
    const [pendingBanId, setPendingBanId] = useState<number | null>(null);
    const [pendingPhotoKey, setPendingPhotoKey] = useState<string | null>(null);

    const query = useInfiniteQuery({
        queryKey: ['admin-members-review'],
        queryFn: ({ pageParam }) => adminMembersApi.review(pageParam, 20),
        initialPageParam: 1,
        getNextPageParam: (lastPage) => {
            const meta = lastPage.meta;
            if (!meta) return undefined;
            return meta.current_page < meta.last_page ? meta.current_page + 1 : undefined;
        },
    });

    const members = query.data?.pages.flatMap((page) => page.data) ?? [];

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

    const patchMemberInCache = (updated: AdminMemberReviewItem) => {
        queryClient.setQueryData<{ pages: { data: AdminMemberReviewItem[] }[]; pageParams: unknown[] }>(
            ['admin-members-review'],
            (old) => {
                if (!old) return old;
                return {
                    ...old,
                    pages: old.pages.map((page) => ({
                        ...page,
                        data: page.data.map((row) => (row.id === updated.id ? updated : row)),
                    })),
                };
            },
        );
    };

    const handleHide = async (member: AdminMemberReviewItem) => {
        if (member.profile_hidden) return;
        if (!window.confirm(t('admin.memberReview.hideConfirm', { name: member.display_name ?? member.id }))) {
            return;
        }
        setPendingHideId(member.id);
        try {
            const updated = await adminMembersApi.hideFromDiscovery(member.id);
            patchMemberInCache(updated);
            toast({ title: t('admin.memberReview.hideSuccess') });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setPendingHideId(null);
        }
    };

    const handleBan = async (member: AdminMemberReviewItem) => {
        if (member.account_status === 'Banned') return;
        if (!window.confirm(t('admin.memberReview.banConfirm', { name: member.display_name ?? member.id }))) {
            return;
        }
        setPendingBanId(member.id);
        try {
            const detail = await adminMembersApi.ban(member.id);
            patchMemberInCache({
                ...member,
                account_status: detail.account_status,
            });
            toast({ title: t('admin.memberReview.banSuccess') });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setPendingBanId(null);
        }
    };

    const handleDeletePhoto = async (member: AdminMemberReviewItem, photoId: number) => {
        if (!window.confirm(t('admin.memberReview.deletePhotoConfirm'))) {
            return;
        }
        const key = `${member.id}:${photoId}`;
        setPendingPhotoKey(key);
        try {
            const updated = await adminMembersApi.softDeletePhoto(member.id, photoId);
            patchMemberInCache(updated);
            toast({ title: t('admin.memberReview.deletePhotoSuccess') });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setPendingPhotoKey(null);
        }
    };

    const genderLabel = (gender: Gender | null) => {
        if (!gender) return t('admin.memberReview.unknown');
        return t(`admin.discoveryRules.genders.${gender}`);
    };

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.memberReview.title')}
                description={t('admin.memberReview.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void query.refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            {query.isLoading ? (
                <div className="space-y-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-36 w-full rounded-xl" />
                    ))}
                </div>
            ) : query.isError ? (
                <p className="text-sm text-destructive">{t('common.error')}</p>
            ) : members.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('admin.memberReview.empty')}</p>
            ) : (
                <ul className="space-y-4">
                    {members.map((member) => (
                        <li
                            key={member.id}
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 lg:flex-row lg:items-start"
                        >
                            <div className="flex shrink-0 flex-wrap gap-2">
                                {member.photos.length === 0 ? (
                                    <div className="flex h-24 w-24 items-center justify-center rounded-lg bg-muted text-xs text-muted-foreground">
                                        {t('admin.memberReview.noPhotos')}
                                    </div>
                                ) : (
                                    member.photos.map((photo) => (
                                        <div key={photo.id} className="relative h-24 w-24 overflow-hidden rounded-lg">
                                            <img
                                                src={photo.url}
                                                alt=""
                                                className="h-full w-full object-cover"
                                            />
                                            <button
                                                type="button"
                                                className="absolute end-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-black/60 text-white hover:bg-black/80 disabled:opacity-50"
                                                disabled={pendingPhotoKey === `${member.id}:${photo.id}`}
                                                aria-label={t('admin.memberReview.deletePhoto')}
                                                onClick={() => void handleDeletePhoto(member, photo.id)}
                                            >
                                                <X className="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    ))
                                )}
                            </div>

                            <div className="min-w-0 flex-1 space-y-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link
                                        to={`/admin/members/${member.id}`}
                                        className="text-base font-medium text-foreground hover:underline"
                                    >
                                        {member.display_name ?? t('admin.memberReview.unnamed')}
                                    </Link>
                                    <span className="text-sm text-muted-foreground">#{member.id}</span>
                                    <Badge
                                        variant={
                                            member.account_status === 'Active'
                                                ? 'success'
                                                : member.account_status === 'Banned'
                                                  ? 'destructive'
                                                  : 'secondary'
                                        }
                                    >
                                        {t(`admin.accountStatus.${member.account_status}`)}
                                    </Badge>
                                    {member.profile_hidden && (
                                        <Badge variant="outline">{t('admin.memberReview.hiddenBadge')}</Badge>
                                    )}
                                </div>
                                <dl className="grid gap-1 text-sm sm:grid-cols-2">
                                    <div>
                                        <dt className="inline text-muted-foreground">
                                            {t('admin.memberReview.gender')}:{' '}
                                        </dt>
                                        <dd className="inline">{genderLabel(member.gender)}</dd>
                                    </div>
                                    <div>
                                        <dt className="inline text-muted-foreground">
                                            {t('admin.memberReview.city')}:{' '}
                                        </dt>
                                        <dd className="inline">
                                            {member.city?.name ?? t('admin.memberReview.unknown')}
                                        </dd>
                                    </div>
                                </dl>
                                {member.bio ? (
                                    <p className="line-clamp-3 text-sm text-muted-foreground">{member.bio}</p>
                                ) : (
                                    <p className="text-sm italic text-muted-foreground">
                                        {t('admin.memberReview.noBio')}
                                    </p>
                                )}
                            </div>

                            <div className="flex shrink-0 flex-col gap-2 sm:flex-row lg:flex-col">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={member.profile_hidden || pendingHideId === member.id}
                                    onClick={() => void handleHide(member)}
                                >
                                    <EyeOff className="me-1.5 h-4 w-4" />
                                    {member.profile_hidden
                                        ? t('admin.memberReview.alreadyHidden')
                                        : t('admin.memberReview.hideFromExplore')}
                                </Button>
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    disabled={member.account_status === 'Banned' || pendingBanId === member.id}
                                    onClick={() => void handleBan(member)}
                                >
                                    <Ban className="me-1.5 h-4 w-4" />
                                    {member.account_status === 'Banned'
                                        ? t('admin.memberReview.alreadyBanned')
                                        : t('admin.memberReview.ban')}
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {query.hasNextPage && <div ref={sentinelRef} className="h-8" aria-hidden />}
            {query.isFetchingNextPage && (
                <p className="text-center text-sm text-muted-foreground">{t('common.loading')}</p>
            )}
        </div>
    );
}
