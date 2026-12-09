import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ChevronDown, Loader2, MapPin, SlidersHorizontal } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { discoveryApi } from '@/api/discovery';
import { locationApi } from '@/api/location';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Badge } from '@/components/ui/badge';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';
import type { DiscoveryFilters, DiscoveryListMeta, DiscoveryMemberCard } from '@/types/api';
import { PublicProfileSheet } from '@/components/profile/PublicProfileSheet';

const AGE_MIN_BOUND = 16;
const AGE_MAX_BOUND = 80;

function memberAge(birthDate: string | null): number | null {
    if (!birthDate) {
        return null;
    }
    const born = new Date(birthDate);
    const today = new Date();
    let age = today.getFullYear() - born.getFullYear();
    const m = today.getMonth() - born.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < born.getDate())) {
        age -= 1;
    }
    return age;
}

function DiscoveryMemberRow({
    member,
    onSelect,
    onVisible,
}: {
    member: DiscoveryMemberCard;
    onSelect: (id: number) => void;
    onVisible?: (id: number) => void;
}) {
    const { t } = useTranslation();
    const age = memberAge(member.birth_date);
    const location = member.city?.name ?? member.province?.name ?? null;
    const isVerified = isVerifiedMember(member.verification_status);
    const rowRef = useRef<HTMLButtonElement | null>(null);

    useEffect(() => {
        const el = rowRef.current;
        if (!el || !onVisible) {
            return undefined;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries[0]?.isIntersecting) {
                    onVisible(member.id);
                }
            },
            { threshold: 0.6 },
        );
        observer.observe(el);

        return () => observer.disconnect();
    }, [member.id, onVisible]);

    return (
        <button ref={rowRef} type="button" onClick={() => onSelect(member.id)} className="w-full text-start">
            <Card className="transition-shadow hover:shadow-md">
                <CardContent className="flex gap-4 p-4">
                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-muted text-lg font-semibold text-muted-foreground">
                        {(member.display_name ?? '?').charAt(0)}
                    </div>
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <UserDisplayName verified={isVerified} className="font-semibold">
                                {member.display_name ?? t('discover.anonymousName')}
                            </UserDisplayName>
                            {member.is_active_now && (
                                <Badge variant="online" className="text-[10px]">
                                    {t('discover.activeNow')}
                                </Badge>
                            )}
                        </div>
                        {(age !== null || location) && (
                            <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                {age !== null && <span>{t('discover.age', { age })}</span>}
                                {location && (
                                    <span className="inline-flex items-center gap-1">
                                        <MapPin className="h-3.5 w-3.5" />
                                        {location}
                                    </span>
                                )}
                            </p>
                        )}
                        {member.bio && (
                            <p className="mt-2 line-clamp-2 text-sm text-muted-foreground">{member.bio}</p>
                        )}
                    </div>
                </CardContent>
            </Card>
        </button>
    );
}

function clampAge(value: string, fallback: number): number {
    const n = Number(value);
    if (!Number.isFinite(n)) {
        return fallback;
    }
    return Math.min(AGE_MAX_BOUND, Math.max(AGE_MIN_BOUND, Math.round(n)));
}

export function DiscoverPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const sentinelRef = useRef<HTMLDivElement | null>(null);
    const endOfListRef = useRef<HTMLDivElement | null>(null);
    const exhaustedMarkedForPeriod = useRef<string | null>(null);
    const seenSent = useRef<Set<number>>(new Set());
    const [selectedUserId, setSelectedUserId] = useState<number | null>(null);
    const [profileOpen, setProfileOpen] = useState(false);
    const [refreshLabel, setRefreshLabel] = useState('');
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [ageMin, setAgeMin] = useState(String(AGE_MIN_BOUND));
    const [ageMax, setAgeMax] = useState(String(AGE_MAX_BOUND));
    const [provinceId, setProvinceId] = useState('');
    const [filtersHydrated, setFiltersHydrated] = useState(false);

    const { data: meta } = useQuery({
        queryKey: ['discovery-meta'],
        queryFn: discoveryApi.meta,
    });

    useEffect(() => {
        if (!meta || filtersHydrated) {
            return;
        }
        const stored = meta.filters;
        setAgeMin(String(stored?.age_min ?? AGE_MIN_BOUND));
        setAgeMax(String(stored?.age_max ?? AGE_MAX_BOUND));
        setProvinceId(stored?.province_id != null ? String(stored.province_id) : '');
        setFiltersHydrated(true);
    }, [meta, filtersHydrated]);

    const serverExhausted = meta?.exhausted === true;

    const {
        data,
        fetchNextPage,
        hasNextPage,
        isFetchingNextPage,
        isLoading,
        isError,
        refetch,
    } = useInfiniteQuery({
        queryKey: ['discovery-list', meta?.period_id, meta?.filters],
        queryFn: ({ pageParam }) => discoveryApi.list(pageParam),
        initialPageParam: 1,
        getNextPageParam: (lastPage) => (lastPage.has_more ? lastPage.page + 1 : undefined),
        enabled: !!meta && !serverExhausted,
    });

    const members = useMemo(
        () => data?.pages.flatMap((page) => page.items) ?? [],
        [data],
    );

    const { data: provinces = [] } = useQuery({
        queryKey: ['provinces'],
        queryFn: locationApi.provinces,
        enabled: filtersOpen || meta?.filters?.province_id != null,
    });

    const updateFiltersMutation = useMutation({
        mutationFn: (filters: DiscoveryFilters | null) => discoveryApi.updateFilters(filters),
        onSuccess: async () => {
            exhaustedMarkedForPeriod.current = null;
            await queryClient.invalidateQueries({ queryKey: ['discovery-meta'] });
            await queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
        },
        onError: (err) => {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const markExhaustedMutation = useMutation({
        mutationFn: () => discoveryApi.markExhausted(),
        onSuccess: (result) => {
            queryClient.setQueryData<DiscoveryListMeta>(['discovery-meta'], (old) =>
                old
                    ? {
                          ...old,
                          exhausted: true,
                          period_id: result.period_id,
                          expires_at: result.expires_at,
                          refresh_in_seconds: result.refresh_in_seconds,
                          max_unlocked_page: 0,
                      }
                    : old,
            );
        },
    });

    useEffect(() => {
        if (!serverExhausted || !meta?.expires_at) {
            setRefreshLabel('');
            return undefined;
        }

        const tick = () => {
            const seconds = Math.max(
                0,
                Math.floor((new Date(meta.expires_at as string).getTime() - Date.now()) / 1000),
            );
            const mins = Math.floor(seconds / 60);
            const secs = seconds % 60;
            setRefreshLabel(`${mins}:${secs.toString().padStart(2, '0')}`);
        };

        tick();
        const id = window.setInterval(tick, 1000);
        return () => window.clearInterval(id);
    }, [meta?.expires_at, serverExhausted]);

    useEffect(() => {
        const el = endOfListRef.current;
        if (!el || !meta?.period_id || serverExhausted || hasNextPage || members.length === 0) {
            return undefined;
        }
        if (exhaustedMarkedForPeriod.current === meta.period_id) {
            return undefined;
        }

        let timer: number | undefined;
        const observer = new IntersectionObserver(
            (entries) => {
                if (!entries[0]?.isIntersecting) {
                    if (timer !== undefined) {
                        window.clearTimeout(timer);
                        timer = undefined;
                    }
                    return;
                }
                if (timer !== undefined) {
                    return;
                }
                timer = window.setTimeout(() => {
                    if (exhaustedMarkedForPeriod.current === meta.period_id) {
                        return;
                    }
                    exhaustedMarkedForPeriod.current = meta.period_id;
                    markExhaustedMutation.mutate(undefined, {
                        onError: () => {
                            exhaustedMarkedForPeriod.current = null;
                        },
                    });
                }, 1500);
            },
            { threshold: 0.6 },
        );

        observer.observe(el);
        return () => {
            observer.disconnect();
            if (timer !== undefined) {
                window.clearTimeout(timer);
            }
        };
    }, [meta?.period_id, serverExhausted, hasNextPage, members.length, markExhaustedMutation]);

    const markCardSeen = useCallback((userId: number) => {
        if (seenSent.current.has(userId)) {
            return;
        }
        seenSent.current.add(userId);
        void discoveryApi.markSeen(userId).catch(() => {
            seenSent.current.delete(userId);
        });
    }, []);

    const handleAutoLoadMore = useCallback(() => {
        if (isFetchingNextPage || !hasNextPage || serverExhausted) {
            return;
        }
        void fetchNextPage().catch((err) => {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        });
    }, [fetchNextPage, hasNextPage, isFetchingNextPage, serverExhausted, t, toast]);

    useEffect(() => {
        const el = sentinelRef.current;
        if (!el || !hasNextPage || serverExhausted) {
            return undefined;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries[0]?.isIntersecting) {
                    handleAutoLoadMore();
                }
            },
            { rootMargin: '120px' },
        );

        observer.observe(el);
        return () => observer.disconnect();
    }, [handleAutoLoadMore, hasNextPage, serverExhausted]);

    const applyFilters = () => {
        const min = clampAge(ageMin, AGE_MIN_BOUND);
        const max = clampAge(ageMax, AGE_MAX_BOUND);
        const normalizedMin = Math.min(min, max);
        const normalizedMax = Math.max(min, max);
        setAgeMin(String(normalizedMin));
        setAgeMax(String(normalizedMax));

        const province = provinceId ? Number(provinceId) : null;
        const isDefaultAge = normalizedMin === AGE_MIN_BOUND && normalizedMax === AGE_MAX_BOUND;

        if (isDefaultAge && province == null) {
            updateFiltersMutation.mutate(null);
            return;
        }

        if (isDefaultAge && province != null) {
            updateFiltersMutation.mutate({
                age_min: null,
                age_max: null,
                province_id: province,
            });
            return;
        }

        updateFiltersMutation.mutate({
            age_min: normalizedMin,
            age_max: normalizedMax,
            province_id: province,
        });
    };

    const clearFilters = () => {
        setAgeMin(String(AGE_MIN_BOUND));
        setAgeMax(String(AGE_MAX_BOUND));
        setProvinceId('');
        updateFiltersMutation.mutate(null);
    };

    const activeFilterSummary = useMemo(() => {
        const f = meta?.filters;
        if (!f) {
            return null;
        }
        const parts: string[] = [];
        if (f.age_min != null && f.age_max != null) {
            parts.push(t('discover.filterAgeRange', { min: f.age_min, max: f.age_max }));
        }
        if (f.province_id != null) {
            const name = provinces.find((p) => p.id === f.province_id)?.name;
            parts.push(name ?? t('discover.filterProvinceId', { id: f.province_id }));
        }
        return parts.length > 0 ? parts.join(' · ') : null;
    }, [meta?.filters, provinces, t]);

    const showCooldownOnly = serverExhausted && members.length === 0;

    return (
        <PageTransition>
            <TopBar title={t('discover.title')} />

            <PageScroll className="flex flex-col gap-4 p-4 pb-6">
                {meta && serverExhausted && (
                    <p className="text-center text-xs text-muted-foreground">
                        {t('discover.cooldownUntil', { time: refreshLabel })}
                    </p>
                )}

                <Card>
                    <button
                        type="button"
                        className="flex w-full items-center justify-between p-4"
                        onClick={() => setFiltersOpen((o) => !o)}
                    >
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <SlidersHorizontal className="h-4 w-4 text-muted-foreground" />
                            {t('discover.filters')}
                        </div>
                        <ChevronDown
                            className={cn(
                                'h-4 w-4 text-muted-foreground transition-transform',
                                filtersOpen && 'rotate-180',
                            )}
                        />
                    </button>

                    {filtersOpen && (
                        <CardContent className="space-y-4 border-t border-border pt-4">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">
                                        {t('discover.ageMin')}
                                    </label>
                                    <Input
                                        type="number"
                                        min={AGE_MIN_BOUND}
                                        max={AGE_MAX_BOUND}
                                        value={ageMin}
                                        onChange={(e) => setAgeMin(e.target.value)}
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">
                                        {t('discover.ageMax')}
                                    </label>
                                    <Input
                                        type="number"
                                        min={AGE_MIN_BOUND}
                                        max={AGE_MAX_BOUND}
                                        value={ageMax}
                                        onChange={(e) => setAgeMax(e.target.value)}
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-medium text-muted-foreground">
                                    {t('discover.provinceFilter')}
                                </label>
                                <Select
                                    value={provinceId || undefined}
                                    onValueChange={(v) => setProvinceId(v === '__all__' ? '' : v)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('discover.anyProvince')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__all__">{t('discover.anyProvince')}</SelectItem>
                                        {provinces.map((p) => (
                                            <SelectItem key={p.id} value={String(p.id)}>
                                                {p.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    onClick={applyFilters}
                                    disabled={updateFiltersMutation.isPending || serverExhausted}
                                >
                                    {updateFiltersMutation.isPending ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        t('discover.applyFilters')
                                    )}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={clearFilters}
                                    disabled={updateFiltersMutation.isPending || serverExhausted}
                                >
                                    {t('discover.clearFilters')}
                                </Button>
                            </div>
                        </CardContent>
                    )}
                </Card>

                {activeFilterSummary && !showCooldownOnly && (
                    <p className="text-center text-xs text-muted-foreground">{activeFilterSummary}</p>
                )}

                {serverExhausted && members.length > 0 && (
                    <p className="rounded-md bg-muted px-3 py-2 text-center text-xs text-muted-foreground">
                        {t('discover.cooldownBanner', { time: refreshLabel })}
                    </p>
                )}

                {showCooldownOnly && (
                    <div className="flex flex-col items-center gap-2 py-10 text-center">
                        <p className="text-sm font-medium">{t('discover.cooldownTitle')}</p>
                        <p className="text-sm text-muted-foreground">
                            {t('discover.cooldownBody', { time: refreshLabel })}
                        </p>
                        <Button
                            variant="outline"
                            className="mt-2"
                            onClick={() => {
                                void queryClient.invalidateQueries({ queryKey: ['discovery-meta'] });
                                void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
                            }}
                        >
                            {t('common.retry')}
                        </Button>
                    </div>
                )}

                {!showCooldownOnly && isLoading && (
                    <div className="flex justify-center py-12">
                        <Loader2 className="h-8 w-8 animate-spin text-brand" />
                    </div>
                )}

                {!showCooldownOnly && isError && (
                    <div className="flex flex-col items-center gap-3 py-8">
                        <p className="text-sm text-muted-foreground">{t('common.error')}</p>
                        <Button variant="outline" onClick={() => void refetch()}>
                            {t('common.retry')}
                        </Button>
                    </div>
                )}

                {!showCooldownOnly && (
                    <div className="flex flex-col gap-3">
                        {members.map((member) => (
                            <DiscoveryMemberRow
                                key={member.id}
                                member={member}
                                onVisible={markCardSeen}
                                onSelect={(id) => {
                                    setSelectedUserId(id);
                                    setProfileOpen(true);
                                }}
                            />
                        ))}
                    </div>
                )}

                {!showCooldownOnly && members.length === 0 && !isLoading && !isError && (
                    <p className="py-12 text-center text-sm text-muted-foreground">{t('discover.empty')}</p>
                )}

                {!showCooldownOnly && hasNextPage && (
                    <div ref={sentinelRef} className="h-1 shrink-0" aria-hidden />
                )}

                {!showCooldownOnly && isFetchingNextPage && (
                    <div className="flex shrink-0 justify-center py-6">
                        <Loader2 className="h-6 w-6 animate-spin text-brand" />
                    </div>
                )}

                {!showCooldownOnly && !hasNextPage && members.length > 0 && (
                    <div ref={endOfListRef} className="shrink-0 pb-8 text-center text-sm text-muted-foreground">
                        {t('discover.endOfList')}
                    </div>
                )}
            </PageScroll>

            <PublicProfileSheet
                userId={selectedUserId}
                open={profileOpen}
                onOpenChange={setProfileOpen}
                onLiked={() => void refetch()}
            />
        </PageTransition>
    );
}
