import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { CircleDollarSign, Crown, Gift, RefreshCw, Shield, Tag } from 'lucide-react';
import { adminPlansApi } from '@/api/admin/plans';
import type { PlanAccess, PlanCatalogItem } from '@/api/plans';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { cn } from '@/lib/utils';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

const DURATIONS = ['1_month', '6_months', '1_year'] as const;
const FEATURES = [
    'discovery_profiles',
    'discovery_boost_days',
    'like_send',
    'like_unlock',
    'profile_view_unlock',
    'direct_message',
    'tag_pair_match',
    'chat_ai_suggest',
    'truth_or_dare',
    'quiz_battle',
] as const;
const ACCESS = ['denied', 'binary', 'quota', 'unlimited'] as const;

const ACCESS_STYLES: Record<PlanAccess, string> = {
    denied: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300',
    binary: 'border-sky-500/30 bg-sky-500/10 text-sky-800 dark:text-sky-300',
    quota: 'border-amber-500/30 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    unlimited: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-800 dark:text-emerald-300',
};

function AccessLegend({ t }: { t: (key: string) => string }) {
    return (
        <div className="flex flex-wrap gap-2 rounded-xl border border-border/80 bg-muted/60 px-4 py-3">
            <span className="me-1 self-center text-xs font-medium text-muted-foreground">
                {t('admin.plans.accessLegend')}:
            </span>
            {ACCESS.map((access) => (
                <span
                    key={access}
                    className={cn(
                        'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium',
                        ACCESS_STYLES[access],
                    )}
                >
                    {t(`admin.plans.accessTypes.${access}`)}
                </span>
            ))}
        </div>
    );
}

function PlanPriceCard({
    plan,
    duration,
    busy,
    fmt,
    onSave,
}: {
    plan: PlanCatalogItem;
    duration: (typeof DURATIONS)[number];
    busy: boolean;
    fmt: (n: number) => string;
    onSave: (duration: string, priceIrr: number, discount: number) => void;
}) {
    const { t } = useTranslation();
    const existing = plan.prices.find((p) => p.duration === duration);
    const fieldId = `${plan.id}-${duration}`;

    return (
        <form
            className="flex flex-col gap-3 rounded-xl border border-border/70 bg-muted/40 p-4"
            onSubmit={(e) => {
                e.preventDefault();
                const form = e.currentTarget;
                const price = Number((form.elements.namedItem('price') as HTMLInputElement).value);
                const discount = Number((form.elements.namedItem('discount') as HTMLInputElement).value);
                onSave(duration, price, discount);
            }}
        >
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm font-semibold text-foreground">
                    {t(`plans.duration.${duration}`)}
                </p>
                {existing && existing.discount_percent > 0 && (
                    <Badge variant="success">−{existing.discount_percent}%</Badge>
                )}
            </div>

            <div className="space-y-1.5">
                <label className="text-xs font-medium text-muted-foreground" htmlFor={`${fieldId}-price`}>
                    {t('admin.plans.priceIrr')}
                </label>
                <Input
                    id={`${fieldId}-price`}
                    name="price"
                    type="number"
                    defaultValue={existing?.base_price_irr ?? 0}
                    min={0}
                    className="bg-card"
                />
            </div>

            <div className="space-y-1.5">
                <label
                    className="text-xs font-medium text-muted-foreground"
                    htmlFor={`${fieldId}-discount`}
                >
                    {t('admin.plans.discountPercent')}
                </label>
                <Input
                    id={`${fieldId}-discount`}
                    name="discount"
                    type="number"
                    defaultValue={existing?.discount_percent ?? 0}
                    min={0}
                    max={100}
                    className="bg-card"
                />
            </div>

            <div className="mt-auto rounded-lg border border-border/60 bg-card px-3 py-2">
                <p className="text-[11px] text-muted-foreground">{t('admin.plans.final')}</p>
                <p className="text-base font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">
                    {existing ? fmt(existing.price_irr) : '—'}{' '}
                    <span className="text-xs font-normal text-muted-foreground">IRR</span>
                </p>
            </div>

            <Button type="submit" size="sm" disabled={busy} className="w-full">
                {t('common.save')}
            </Button>
        </form>
    );
}

function EntitlementRow({
    plan,
    feature,
    busy,
    onSave,
}: {
    plan: PlanCatalogItem;
    feature: (typeof FEATURES)[number];
    busy: boolean;
    onSave: (feature: string, access: string, quota: number | null) => void;
}) {
    const { t } = useTranslation();
    const row = plan.entitlements[feature];
    const serverAccess = (row?.access ?? 'denied') as PlanAccess;
    const serverQuota = row?.quota_limit ?? 0;
    const [access, setAccess] = useState<PlanAccess>(serverAccess);
    const [quota, setQuota] = useState(String(serverQuota));

    useEffect(() => {
        setAccess(serverAccess);
        setQuota(String(serverQuota));
    }, [serverAccess, serverQuota]);

    return (
        <div className="grid grid-cols-1 items-center gap-3 border-b border-border/60 px-4 py-3 last:border-b-0 sm:grid-cols-[minmax(0,1.4fr)_minmax(140px,0.9fr)_minmax(100px,0.6fr)]">
            <div className="min-w-0">
                <p className="text-sm font-medium text-foreground">{t(`planFeature.${feature}`)}</p>
                <p className="truncate font-mono text-[11px] text-muted-foreground">{feature}</p>
            </div>

            <Select
                value={access}
                disabled={busy}
                onValueChange={(value) => {
                    const next = value as PlanAccess;
                    setAccess(next);
                    void onSave(feature, next, next === 'quota' ? Number(quota) || 0 : null);
                }}
            >
                <SelectTrigger
                    className={cn('h-10 border shadow-none', ACCESS_STYLES[access])}
                    aria-label={t('admin.plans.access')}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {ACCESS.map((item) => (
                        <SelectItem key={item} value={item}>
                            <span className="inline-flex items-center gap-2">
                                <span
                                    className={cn(
                                        'h-2 w-2 rounded-full',
                                        item === 'denied' && 'bg-red-500',
                                        item === 'binary' && 'bg-sky-500',
                                        item === 'quota' && 'bg-amber-500',
                                        item === 'unlimited' && 'bg-emerald-500',
                                    )}
                                />
                                {t(`admin.plans.accessTypes.${item}`)}
                            </span>
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Input
                type="number"
                className={cn('h-10 bg-card', access !== 'quota' && 'opacity-40')}
                value={quota}
                min={0}
                disabled={busy || access !== 'quota'}
                aria-label={t('admin.plans.quota')}
                onChange={(e) => setQuota(e.target.value)}
                onBlur={() => {
                    if (access !== 'quota') return;
                    void onSave(feature, access, Number(quota) || 0);
                }}
            />
        </div>
    );
}

export function AdminPlansPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const { data, isLoading, refetch, isFetching } = useQuery({
        queryKey: ['admin-plans'],
        queryFn: adminPlansApi.list,
    });
    const [busy, setBusy] = useState(false);

    const fmt = (n: number) => new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(n);

    const invalidate = () => queryClient.invalidateQueries({ queryKey: ['admin-plans'] });

    const savePrice = async (plan: PlanCatalogItem, duration: string, priceIrr: number, discount: number) => {
        setBusy(true);
        try {
            await adminPlansApi.upsertPrice(plan.id, {
                duration,
                price_irr: priceIrr,
                discount_type: discount > 0 ? 'percentage' : 'none',
                discount_value: discount,
                is_active: true,
            });
            toast({ title: t('admin.plans.saved') });
            void invalidate();
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        } finally {
            setBusy(false);
        }
    };

    const saveEntitlement = async (
        plan: PlanCatalogItem,
        feature: string,
        access: string,
        quota: number | null,
    ) => {
        setBusy(true);
        try {
            await adminPlansApi.upsertEntitlement(plan.id, {
                feature_key: feature,
                access,
                quota_limit: access === 'quota' ? quota : null,
            });
            toast({ title: t('admin.plans.saved') });
            void invalidate();
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        } finally {
            setBusy(false);
        }
    };

    const toggleActive = async (plan: PlanCatalogItem, checked: boolean) => {
        setBusy(true);
        try {
            await adminPlansApi.update(plan.id, { is_active: checked });
            toast({ title: t('admin.plans.saved') });
            void invalidate();
        } catch (err) {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.plans.title')}
                description={t('admin.plans.subtitle')}
                actions={
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => void refetch()}
                        disabled={isFetching}
                    >
                        <RefreshCw className={cn('me-1.5 h-3.5 w-3.5', isFetching && 'animate-spin')} />
                        {t('common.refresh')}
                    </Button>
                }
            />

            <AccessLegend t={t} />

            {isLoading || !data ? (
                <div className="space-y-4">
                    <Skeleton className="h-40 w-full rounded-2xl" />
                    <Skeleton className="h-64 w-full rounded-2xl" />
                </div>
            ) : data.length === 0 ? (
                <Card>
                    <CardContent className="py-12 text-center text-sm text-muted-foreground">
                        {t('admin.plans.empty')}
                    </CardContent>
                </Card>
            ) : (
                data.map((plan) => (
                    <Card
                        key={plan.id}
                        className={cn(
                            'overflow-hidden border-border/80',
                            !plan.is_active && 'opacity-75',
                        )}
                    >
                        <div
                            className={cn(
                                'h-1.5 w-full',
                                plan.is_free_tier
                                    ? 'bg-gradient-to-l from-sky-400/80 to-sky-600/70'
                                    : 'bg-gradient-to-l from-brand/70 to-brand',
                            )}
                        />

                        <CardHeader className="gap-4 sm:flex-row sm:items-start sm:justify-between">
                            <div className="min-w-0 space-y-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle className="text-xl">{plan.name}</CardTitle>
                                    {plan.is_free_tier ? (
                                        <Badge variant="secondary" className="gap-1">
                                            <Gift className="h-3 w-3" />
                                            {t('admin.plans.freeTier')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="default" className="gap-1">
                                            <Crown className="h-3 w-3" />
                                            {t('admin.plans.paidTier')}
                                        </Badge>
                                    )}
                                    <Badge variant={plan.is_active ? 'success' : 'outline'}>
                                        {plan.is_active
                                            ? t('admin.plans.active')
                                            : t('admin.plans.inactive')}
                                    </Badge>
                                </div>
                                <CardDescription className="flex flex-wrap items-center gap-2">
                                    <span className="inline-flex items-center gap-1 font-mono text-xs">
                                        <Tag className="h-3 w-3" />
                                        {plan.code}
                                    </span>
                                    {plan.description ? <span>· {plan.description}</span> : null}
                                </CardDescription>
                            </div>

                            <div className="flex shrink-0 items-center gap-3 rounded-xl border border-border/70 bg-muted/50 px-3 py-2">
                                <span className="text-sm text-muted-foreground">
                                    {t('admin.plans.active')}
                                </span>
                                <Switch
                                    checked={plan.is_active}
                                    disabled={busy}
                                    onCheckedChange={(checked) => void toggleActive(plan, checked)}
                                />
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-6">
                            {!plan.is_free_tier && (
                                <section className="space-y-3">
                                    <div className="flex items-center gap-2">
                                        <CircleDollarSign className="h-4 w-4 text-brand" />
                                        <h3 className="text-sm font-semibold text-foreground">
                                            {t('admin.plans.pricesSection')}
                                        </h3>
                                    </div>
                                    <div className="grid gap-3 md:grid-cols-3">
                                        {DURATIONS.map((duration) => {
                                            const existing = plan.prices.find((p) => p.duration === duration);
                                            return (
                                                <PlanPriceCard
                                                    key={`${plan.id}-${duration}-${existing?.base_price_irr ?? 0}-${existing?.discount_percent ?? 0}-${existing?.price_irr ?? 0}`}
                                                    plan={plan}
                                                    duration={duration}
                                                    busy={busy}
                                                    fmt={fmt}
                                                    onSave={(d, price, discount) =>
                                                        void savePrice(plan, d, price, discount)
                                                    }
                                                />
                                            );
                                        })}
                                    </div>
                                </section>
                            )}

                            <section className="space-y-3">
                                <div className="flex items-center gap-2">
                                    <Shield className="h-4 w-4 text-brand" />
                                    <h3 className="text-sm font-semibold text-foreground">
                                        {t('admin.plans.entitlementsSection')}
                                    </h3>
                                </div>

                                <div className="overflow-hidden rounded-xl border border-border/70 bg-muted/30">
                                    <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(140px,0.9fr)_minmax(100px,0.6fr)] gap-3 border-b border-border/70 bg-muted/70 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground sm:grid">
                                        <span>{t('admin.plans.feature')}</span>
                                        <span>{t('admin.plans.access')}</span>
                                        <span>{t('admin.plans.quota')}</span>
                                    </div>
                                    {FEATURES.map((feature) => (
                                        <EntitlementRow
                                            key={`${plan.id}-${feature}`}
                                            plan={plan}
                                            feature={feature}
                                            busy={busy}
                                            onSave={(f, access, quota) =>
                                                void saveEntitlement(plan, f, access, quota)
                                            }
                                        />
                                    ))}
                                </div>
                            </section>
                        </CardContent>
                    </Card>
                ))
            )}
        </div>
    );
}
