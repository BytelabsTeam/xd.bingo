import { useEffect, useRef, useState } from 'react';
import { ChevronDown, Loader2, SlidersHorizontal, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { locationApi } from '@/api/location';
import { matchApi } from '@/api/match';
import { aiOnboardingApi } from '@/api/ai-onboarding';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useMatchPolling } from '@/hooks/useMatchPolling';
import { useLocale } from '@/hooks/useLocale';
import { useAuth } from '@/hooks/useAuth';
import { useToast } from '@/components/ui/toast';
import { seedActiveSessionFromMatch } from '@/lib/chat-cache';
import { cn, formatTime } from '@/lib/utils';
import type { MatchPreference } from '@/types/api';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

const preferences: MatchPreference[] = ['Anyone', 'MaleOnly', 'FemaleOnly'];

export function ChatRandomPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { locale } = useLocale();
    const { refreshMember } = useAuth();
    const { toast } = useToast();

    const [preference, setPreference] = useState<MatchPreference | null>(null);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [ageMin, setAgeMin] = useState('');
    const [ageMax, setAgeMax] = useState('');
    const [provinceId, setProvinceId] = useState('');
    const [cityId, setCityId] = useState('');
    const [selectedTagIds, setSelectedTagIds] = useState<number[]>([]);
    const [joining, setJoining] = useState(false);
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);
    const matchedHandledRef = useRef<number | null>(null);

    const { data: status, refetch: refetchStatus } = useMatchPolling(true);
    const isSearching = status?.state === 'searching';
    const isMatched = status?.state === 'matched';

    const { data: onboardingStatus } = useQuery({
        queryKey: ['ai-onboarding-status'],
        queryFn: aiOnboardingApi.status,
    });

    const desiredTags = onboardingStatus?.tags.desired ?? [];

    const { data: provinces = [] } = useQuery({
        queryKey: ['provinces'],
        queryFn: locationApi.provinces,
        enabled: filtersOpen,
    });

    const { data: cities = [] } = useQuery({
        queryKey: ['cities', provinceId],
        queryFn: () => locationApi.cities(Number(provinceId)),
        enabled: filtersOpen && !!provinceId,
    });

    useEffect(() => {
        if (!isMatched || !status?.session?.id) return;
        if (matchedHandledRef.current === status.session.id) return;

        matchedHandledRef.current = status.session.id;
        seedActiveSessionFromMatch(queryClient, status.session);
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        toast({
            title: t('match.matched'),
            description: t('chat.hub.matchedHint'),
        });
    }, [isMatched, status?.session, status?.session?.id, queryClient, toast, t]);

    const preferenceLabel = (p: MatchPreference) => {
        switch (p) {
            case 'Anyone':
                return t('match.anyone');
            case 'MaleOnly':
                return t('match.maleOnly');
            case 'FemaleOnly':
                return t('match.femaleOnly');
        }
    };

    const handleJoin = async () => {
        setJoining(true);
        try {
            await matchApi.join({
                ...(preference ? { match_preference: preference } : {}),
                age_min: ageMin ? Number(ageMin) : null,
                age_max: ageMax ? Number(ageMax) : null,
                filter_province_id: provinceId ? Number(provinceId) : null,
                filter_city_id: cityId ? Number(cityId) : null,
                desired_tag_ids: selectedTagIds.length ? selectedTagIds : null,
            });
            await refreshMember();
            await refetchStatus();
            queryClient.invalidateQueries({ queryKey: ['match-status'] });
        } catch (err) {
            if (isPlanGateError(err)) {
                setPlanGateError(err);
                setPlanGateOpen(true);
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setJoining(false);
        }
    };

    const handleLeave = async () => {
        try {
            await matchApi.leave();
            await refetchStatus();
        } catch {
            toast({ title: t('common.error'), variant: 'destructive' });
        }
    };

    if (isMatched && status?.session?.id) {
        const sessionId = status.session.id;
        return (
            <PageTransition>
                <TopBar title={t('match.title')} onBack={() => navigate('/chat')} />
                <div className="flex flex-1 flex-col items-center justify-center gap-6 px-6 pb-12">
                    <div className="flex h-20 w-20 items-center justify-center rounded-full bg-brand/15">
                        <span className="text-3xl">✓</span>
                    </div>
                    <div className="text-center">
                        <h2 className="text-xl font-semibold">{t('match.matched')}</h2>
                        <p className="mt-2 text-sm text-muted-foreground">{t('chat.hub.matchedHint')}</p>
                    </div>
                    <div className="flex w-full max-w-xs flex-col gap-3">
                        <Button size="lg" onClick={() => navigate(`/chat/${sessionId}`)}>
                            {t('chat.hub.openActive')}
                        </Button>
                        <Button variant="outline" onClick={() => navigate('/chat')}>
                            {t('chat.hub.backToList')}
                        </Button>
                    </div>
                </div>
            </PageTransition>
        );
    }

    if (isSearching) {
        const joinedAt = status?.queue?.joined_at;
        return (
            <PageTransition>
                <TopBar title={t('match.title')} onBack={() => navigate('/chat')} />
                <div className="flex flex-1 flex-col items-center justify-center gap-8 px-6 pb-12">
                    <div className="relative flex h-32 w-32 items-center justify-center">
                        <span className="absolute h-32 w-32 animate-ping rounded-full bg-brand/10" />
                        <span className="absolute h-24 w-24 animate-pulse rounded-full bg-brand/15" />
                        <Loader2 className="relative h-10 w-10 animate-spin text-brand" />
                    </div>
                    <div className="text-center">
                        <h2 className="text-xl font-semibold">{t('match.searching')}</h2>
                        <p className="mt-2 text-sm text-muted-foreground">{t('chat.hub.searchingHint')}</p>
                        {joinedAt && (
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t('match.waitingSince', { time: formatTime(joinedAt, locale) })}
                            </p>
                        )}
                    </div>
                    <Button variant="outline" onClick={handleLeave} className="w-full max-w-xs">
                        {t('match.leaveQueue')}
                    </Button>
                </div>
            </PageTransition>
        );
    }

    return (
        <PageTransition>
            <TopBar title={t('match.title')} onBack={() => navigate('/chat')} />

            <PageScroll className="flex flex-col gap-6 p-6">
                <div>
                    <p className="mb-3 text-sm font-medium text-foreground">{t('match.preference')}</p>
                    <p className="mb-3 text-xs text-muted-foreground">{t('match.preferenceDefaultHint')}</p>
                    <div className="flex flex-wrap gap-2">
                        {preferences.map((p) => (
                            <button
                                key={p}
                                type="button"
                                onClick={() => setPreference((current) => (current === p ? null : p))}
                                className={cn(
                                    'rounded-full px-4 py-2 text-sm font-medium transition-colors',
                                    preference === p
                                        ? 'bg-brand text-white shadow-sm'
                                        : 'bg-card text-foreground ring-1 ring-border hover:bg-muted',
                                )}
                            >
                                {preferenceLabel(p)}
                            </button>
                        ))}
                    </div>
                </div>

                <Card>
                    <button
                        type="button"
                        className="flex w-full items-center justify-between p-4"
                        onClick={() => setFiltersOpen((o) => !o)}
                    >
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <SlidersHorizontal className="h-4 w-4 text-muted-foreground" />
                            {t('match.filters')}
                        </div>
                        <ChevronDown
                            className={cn('h-4 w-4 text-muted-foreground transition-transform', filtersOpen && 'rotate-180')}
                        />
                    </button>

                    {filtersOpen && (
                        <CardContent className="space-y-4 border-t border-border pt-4">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">{t('match.ageMin')}</label>
                                    <Input
                                        type="number"
                                        min={18}
                                        max={100}
                                        value={ageMin}
                                        onChange={(e) => setAgeMin(e.target.value)}
                                        placeholder="18"
                                    />
                                </div>
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">{t('match.ageMax')}</label>
                                    <Input
                                        type="number"
                                        min={18}
                                        max={100}
                                        value={ageMax}
                                        onChange={(e) => setAgeMax(e.target.value)}
                                        placeholder="35"
                                    />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-medium text-muted-foreground">{t('match.locationFilter')}</label>
                                <Select
                                    value={provinceId}
                                    onValueChange={(v) => {
                                        setProvinceId(v);
                                        setCityId('');
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('onboarding.selectProvince')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {provinces.map((p) => (
                                            <SelectItem key={p.id} value={String(p.id)}>
                                                {p.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {provinceId && (
                                <Select value={cityId} onValueChange={setCityId}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('onboarding.selectCity')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {cities.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}

                            {desiredTags.length > 0 && (
                                <div className="space-y-2">
                                    <label className="text-xs font-medium text-muted-foreground">
                                        {t('match.tagFilter')}
                                    </label>
                                    <div className="flex flex-wrap gap-2">
                                        {desiredTags.map((tag) => {
                                            const selected = selectedTagIds.includes(tag.id);
                                            return (
                                                <button
                                                    key={tag.id}
                                                    type="button"
                                                    onClick={() =>
                                                        setSelectedTagIds((current) =>
                                                            selected
                                                                ? current.filter((id) => id !== tag.id)
                                                                : [...current, tag.id],
                                                        )
                                                    }
                                                    className={cn(
                                                        'rounded-full px-3 py-1 text-xs font-medium ring-1 ring-border',
                                                        selected && 'bg-brand text-white ring-brand',
                                                    )}
                                                >
                                                    {tag.name}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {(ageMin || ageMax || provinceId || cityId) && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => {
                                        setAgeMin('');
                                        setAgeMax('');
                                        setProvinceId('');
                                        setCityId('');
                                    }}
                                >
                                    <X className="h-4 w-4" />
                                    {t('common.cancel')}
                                </Button>
                            )}
                        </CardContent>
                    )}
                </Card>

                <div className="mt-auto">
                    <Button className="w-full" size="lg" onClick={handleJoin} disabled={joining}>
                        {joining ? t('match.joining') : t('match.joinQueue')}
                    </Button>
                </div>
            </PageScroll>

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </PageTransition>
    );
}
