import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { adminAccountDeletionApi } from '@/api/admin/accountDeletion';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { AnalyticsBarChart } from '@/components/admin/member-analytics/AnalyticsBarChart';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';

export function AdminAccountDeletionAnalyticsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');

    const { data, isLoading } = useQuery({
        queryKey: ['admin-account-deletion-analytics', from, to],
        queryFn: () =>
            adminAccountDeletionApi.analytics({
                from: from || undefined,
                to: to || undefined,
            }),
    });

    return (
        <div>
            <AdminPageHeader
                title={t('admin.accountDeletion.analyticsTitle')}
                description={t('admin.accountDeletion.analyticsDescription')}
            />

            <div className="mb-6 grid gap-3 sm:grid-cols-2">
                <Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                <Input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
            </div>

            {isLoading || !data ? (
                <Skeleton className="h-40 w-full" />
            ) : (
                <div className="space-y-6">
                    <AdminStatCard
                        title={t('admin.accountDeletion.totalDeletions')}
                        value={data.total_deletions}
                        icon={Trash2}
                    />

                    {data.questions.map((question, index) => (
                        <Card key={`${question.question_id}-${question.prompt_fa}-${index}`}>
                            <CardHeader>
                                <h3 className="font-semibold">{question.prompt_fa}</h3>
                                <p className="text-xs text-muted-foreground">
                                    {t(`admin.accountDeletion.types.${question.type}`)} ·{' '}
                                    {t('admin.accountDeletion.answerCount', {
                                        count: question.answer_count,
                                    })}
                                </p>
                            </CardHeader>
                            <CardContent>
                                {question.options && question.options.length > 0 && (
                                    <AnalyticsBarChart
                                        data={question.options.map((o) => ({
                                            key: o.label_fa,
                                            name: o.label_fa,
                                            value: o.count,
                                        }))}
                                    />
                                )}
                                {question.scale_distribution &&
                                    question.scale_distribution.length > 0 && (
                                        <AnalyticsBarChart
                                            data={question.scale_distribution.map((o) => ({
                                                key: String(o.value),
                                                name: String(o.value),
                                                value: o.count,
                                            }))}
                                        />
                                    )}
                                {question.type === 'FreeText' && (
                                    <p className="text-sm text-muted-foreground">
                                        {t('admin.accountDeletion.freeTextCount', {
                                            count: question.free_text_count ?? 0,
                                        })}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    ))}

                    <Card>
                        <CardHeader>
                            <h3 className="font-semibold">
                                {t('admin.accountDeletion.recentFreeText')}
                            </h3>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {data.recent_free_text.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('admin.accountDeletion.noFreeText')}
                                </p>
                            ) : (
                                data.recent_free_text.map((row) => (
                                    <div
                                        key={`${row.event_id}-${row.created_at}`}
                                        className="rounded-lg border p-3"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {row.prompt_fa}
                                            {row.created_at
                                                ? ` · ${formatDateTime(row.created_at, locale)}`
                                                : ''}
                                        </p>
                                        <p className="mt-1 text-sm">{row.free_text}</p>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            )}
        </div>
    );
}
