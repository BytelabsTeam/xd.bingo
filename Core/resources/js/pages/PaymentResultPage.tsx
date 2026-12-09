import { CheckCircle2, Loader2, XCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { plansApi } from '@/api/plans';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { PaymentStatus } from '@/types/api';

export function PaymentResultPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { paymentId } = useParams<{ paymentId: string }>();
    const id = Number(paymentId);

    const { data: payment } = useQuery({
        queryKey: ['payment', id],
        queryFn: () => plansApi.paymentStatus(id),
        enabled: Number.isFinite(id),
        refetchInterval: (query) => {
            const status = query.state.data?.status;
            return status && status !== 'Pending' ? false : 3000;
        },
    });

    const status: PaymentStatus = payment?.status ?? 'Pending';
    const isPending = status === 'Pending';
    const isPaid = status === 'Paid';

    const view = isPaid
        ? {
              icon: <CheckCircle2 className="h-14 w-14 text-emerald-500" />,
              title: t('purchase.result.successTitle'),
              desc: t('purchase.result.successDesc'),
          }
        : isPending
          ? {
                icon: <Loader2 className="h-14 w-14 animate-spin text-brand" />,
                title: t('purchase.result.pendingTitle'),
                desc: t('purchase.result.pendingDesc'),
            }
          : {
                icon: <XCircle className="h-14 w-14 text-destructive" />,
                title: t('purchase.result.failedTitle'),
                desc: t('purchase.result.failedDesc'),
            };

    return (
        <PageTransition>
            <TopBar title={t('plans.title')} onBack={() => navigate('/plans')} />
            <PageScroll className="p-6">
                <Card>
                    <CardContent className="flex flex-col items-center gap-4 py-10 text-center">
                        {view.icon}
                        <h2 className="text-lg font-semibold">{view.title}</h2>
                        <p className="text-sm text-muted-foreground">{view.desc}</p>
                        {isPending && payment?.payment_link && (
                            <Button variant="outline" onClick={() => window.open(payment.payment_link!, '_blank')}>
                                {t('purchase.result.openGateway')}
                            </Button>
                        )}
                        {!isPending && (
                            <Button className="w-full" onClick={() => navigate('/plans')}>
                                {t('purchase.result.backToPlans')}
                            </Button>
                        )}
                        {!isPaid && !isPending && (
                            <Button variant="outline" className="w-full" onClick={() => navigate('/plans')}>
                                {t('purchase.result.tryAgain')}
                            </Button>
                        )}
                    </CardContent>
                </Card>
            </PageScroll>
        </PageTransition>
    );
}
