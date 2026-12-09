import { Check, Loader2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { plansApi, type PlanCatalogItem, type PlanPrice } from '@/api/plans';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

const DURATION_KEYS: Record<string, string> = {
    '1_month': 'plans.duration.1_month',
    '6_months': 'plans.duration.6_months',
    '1_year': 'plans.duration.1_year',
};

export function PlansPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();
    const { toast } = useToast();
    const [selectedPriceId, setSelectedPriceId] = useState<number | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const { data: me } = useQuery({ queryKey: ['plans-me'], queryFn: plansApi.me });
    const { data: catalog, isLoading } = useQuery({ queryKey: ['plans-catalog'], queryFn: plansApi.catalog });

    const formatToman = (priceIrr: number) =>
        new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(Math.round(priceIrr / 10));

    const handleConfirm = async () => {
        if (selectedPriceId === null) return;
        setSubmitting(true);
        try {
            const result = await plansApi.initiatePurchase(
                selectedPriceId,
                `${window.location.origin}/plans`,
            );
            if (result.redirect_url) {
                window.open(result.redirect_url, '_blank', 'noopener');
            }
            navigate(`/plans/payment/${result.payment_id}`);
        } catch (error) {
            toast({ variant: 'destructive', title: resolveApiErrorMessage(error, t) });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <PageTransition>
            <TopBar title={t('plans.title')} />
            <PageScroll className="flex flex-col gap-6 p-6">
                {me && (
                    <div className="rounded-2xl bg-gradient-to-br from-zinc-800 to-zinc-900 px-5 py-4 text-white">
                        <p className="text-xs uppercase tracking-wide text-zinc-400">{t('plans.current')}</p>
                        <p className="mt-1 text-2xl font-semibold">{me.subscription.plan.name}</p>
                        {me.subscription.ends_at && (
                            <p className="mt-1 text-sm text-zinc-300">
                                {t('plans.endsAt', {
                                    date: new Date(me.subscription.ends_at).toLocaleDateString(
                                        locale === 'fa' ? 'fa-IR' : 'en-US',
                                    ),
                                })}
                            </p>
                        )}
                    </div>
                )}

                <p className="text-sm text-muted-foreground">{t('plans.subtitle')}</p>

                {isLoading ? (
                    <div className="space-y-3">
                        {[1, 2, 3].map((i) => (
                            <Skeleton key={i} className="h-28 w-full" />
                        ))}
                    </div>
                ) : !catalog || catalog.length === 0 ? (
                    <p className="py-12 text-center text-sm text-muted-foreground">{t('plans.noPlans')}</p>
                ) : (
                    <div className="space-y-5">
                        {catalog.map((plan: PlanCatalogItem) => (
                            <div key={plan.id} className="space-y-2">
                                <div>
                                    <h2 className="text-base font-semibold">{plan.name}</h2>
                                    {plan.description && (
                                        <p className="text-xs text-muted-foreground">{plan.description}</p>
                                    )}
                                </div>
                                {plan.prices.map((price: PlanPrice) => {
                                    const selected = price.id === selectedPriceId;
                                    return (
                                        <button
                                            key={price.id}
                                            type="button"
                                            disabled={!price.is_purchasable}
                                            onClick={() => price.is_purchasable && setSelectedPriceId(price.id)}
                                            className={`flex w-full items-center justify-between rounded-xl border px-4 py-3 text-start transition ${
                                                selected
                                                    ? 'border-brand ring-2 ring-brand/30'
                                                    : 'border-border hover:border-brand/40'
                                            } disabled:opacity-50`}
                                        >
                                            <div>
                                                <p className="text-sm font-medium">
                                                    {t(DURATION_KEYS[price.duration] ?? price.duration)}
                                                </p>
                                                {price.discount_percent > 0 && (
                                                    <p className="text-xs text-emerald-600">
                                                        {t('purchase.discountBadge', { percent: price.discount_percent })}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <div className="text-end">
                                                    {price.discount_amount_irr > 0 && (
                                                        <p className="text-xs text-muted-foreground line-through">
                                                            {formatToman(price.base_price_irr)}
                                                        </p>
                                                    )}
                                                    <p className="text-sm font-bold">{formatToman(price.price_irr)}</p>
                                                    <p className="text-[11px] text-muted-foreground">{t('purchase.toman')}</p>
                                                </div>
                                                {selected && <Check className="h-5 w-5 text-brand" />}
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                )}

                <Button className="w-full" disabled={selectedPriceId === null || submitting} onClick={handleConfirm}>
                    {submitting ? <Loader2 className="h-4 w-4 animate-spin" /> : t('plans.confirm')}
                </Button>
            </PageScroll>
        </PageTransition>
    );
}
