import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { adminMembersApi } from '@/api/admin/members';
import {
    AdminDataTable,
    AdminEmptyState,
    AdminTableBody,
    AdminTableCell,
    AdminTableHead,
    AdminTableHeaderCell,
    AdminTableRow,
} from '@/components/admin/AdminDataTable';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';
import { CalendarClock, CreditCard, Sparkles } from 'lucide-react';

interface Member360EconomyTabProps {
    userId: number;
}

export function Member360EconomyTab({ userId }: Member360EconomyTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    const insightsQuery = useQuery({
        queryKey: ['admin-member-insights-economy', userId],
        queryFn: () => adminMembersApi.insightsEconomy(userId),
        enabled: userId > 0,
    });

    const economy = insightsQuery.data?.economy;

    const formatIrr = (amount: number) =>
        new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(amount);

    if (insightsQuery.isLoading && !economy) {
        return <Skeleton className="h-96 w-full rounded-xl" />;
    }

    if (!economy) {
        return <AdminEmptyState message={t('common.error')} />;
    }

    const planName = economy.current_plan?.name ?? economy.subscription?.plan?.name ?? 'Free';
    const endsAt = economy.subscription?.ends_at
        ? formatDateTime(economy.subscription.ends_at, locale)
        : t('admin.member360.none');

    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <AdminStatCard
                    title={t('admin.member360.economy.currentPlan')}
                    value={planName}
                    subtitle={economy.subscription?.status ?? undefined}
                    icon={Sparkles}
                    iconClassName="text-amber-600 bg-amber-500/15"
                />
                <AdminStatCard
                    title={t('admin.member360.economy.endsAt')}
                    value={endsAt}
                    subtitle={
                        economy.scheduled
                            ? t('admin.member360.economy.scheduled', {
                                  plan: economy.scheduled.plan?.name ?? '',
                              })
                            : undefined
                    }
                    icon={CalendarClock}
                    iconClassName="text-violet-600 bg-violet-50"
                />
                <AdminStatCard
                    title={t('admin.member360.economy.lifetimePurchased')}
                    value={`${formatIrr(economy.lifetime_purchased_irr ?? 0)} IRR`}
                    icon={CreditCard}
                    iconClassName="text-emerald-600 bg-emerald-500/15"
                />
            </div>

            {economy.remaining_quotas && Object.keys(economy.remaining_quotas).length > 0 && (
                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t('admin.member360.economy.remainingQuotas')}</h3>
                    </CardHeader>
                    <CardContent className="grid gap-2 sm:grid-cols-2 text-sm">
                        {Object.entries(economy.remaining_quotas).map(([key, remaining]) => (
                            <div key={key} className="flex justify-between rounded-lg bg-muted px-3 py-2">
                                <span className="text-muted-foreground">{t(`planFeature.${key}`, key)}</span>
                                <span className="font-medium">
                                    {remaining === null ? t('admin.member360.economy.unlimited') : remaining}
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.economy.subscriptions')}</h3>
                </CardHeader>
                <CardContent>
                    {!economy.subscriptions?.length ? (
                        <AdminEmptyState message={t('admin.member360.economy.noSubscriptions')} />
                    ) : (
                        <AdminDataTable>
                            <AdminTableHead>
                                <AdminTableRow>
                                    <AdminTableHeaderCell>{t('admin.member360.colPlan')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.member360.colStatus')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.member360.colSource')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.member360.colStarts')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.member360.colEnds')}</AdminTableHeaderCell>
                                </AdminTableRow>
                            </AdminTableHead>
                            <AdminTableBody>
                                {economy.subscriptions.map((row) => (
                                    <AdminTableRow key={row.id}>
                                        <AdminTableCell className="font-medium">{row.plan_code ?? '—'}</AdminTableCell>
                                        <AdminTableCell>{row.status ?? '—'}</AdminTableCell>
                                        <AdminTableCell>{row.source ?? '—'}</AdminTableCell>
                                        <AdminTableCell>
                                            {row.starts_at ? formatDateTime(row.starts_at, locale) : '—'}
                                        </AdminTableCell>
                                        <AdminTableCell>
                                            {row.ends_at ? formatDateTime(row.ends_at, locale) : '—'}
                                        </AdminTableCell>
                                    </AdminTableRow>
                                ))}
                            </AdminTableBody>
                        </AdminDataTable>
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.economy.payments')}</h3>
                </CardHeader>
                <CardContent>
                    {!economy.payments?.length ? (
                        <AdminEmptyState message={t('admin.member360.noTransactions')} />
                    ) : (
                        <AdminDataTable>
                            <AdminTableHead>
                                <AdminTableRow>
                                    <AdminTableHeaderCell>{t('admin.member360.colDate')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.member360.colStatus')}</AdminTableHeaderCell>
                                    <AdminTableHeaderCell>{t('admin.revenue.colIrr')}</AdminTableHeaderCell>
                                </AdminTableRow>
                            </AdminTableHead>
                            <AdminTableBody>
                                {economy.payments.map((payment) => (
                                    <AdminTableRow key={payment.id}>
                                        <AdminTableCell>
                                            {payment.created_at ? formatDateTime(payment.created_at, locale) : '—'}
                                        </AdminTableCell>
                                        <AdminTableCell>{payment.status ?? '—'}</AdminTableCell>
                                        <AdminTableCell>{formatIrr(payment.amount_irr)} IRR</AdminTableCell>
                                    </AdminTableRow>
                                ))}
                            </AdminTableBody>
                        </AdminDataTable>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
