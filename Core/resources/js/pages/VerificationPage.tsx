import { useState } from 'react';
import { Loader2, ShieldCheck } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { verificationApi } from '@/api/verification';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { VerifiedBadge } from '@/components/ui/verified-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { JalaliDatePicker } from '@/components/ui/jalali-date-picker';
import { Card, CardContent } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

export function VerificationPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();

    const { data: status, isLoading } = useQuery({
        queryKey: ['verification-status'],
        queryFn: verificationApi.status,
    });

    const [step, setStep] = useState<'intro' | 'form' | 'done'>('intro');
    const [nationalId, setNationalId] = useState('');
    const [birthDate, setBirthDate] = useState('');
    const [loading, setLoading] = useState(false);

    const isVerified = status?.status === 'Verified';

    const handleStart = async () => {
        setLoading(true);
        try {
            await verificationApi.start();
            setStep('form');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    const handleSubmit = async () => {
        setLoading(true);
        try {
            await verificationApi.submit({ national_id: nationalId, birth_date: birthDate });
            await Promise.all([
                queryClient.invalidateQueries({ queryKey: ['verification-status'] }),
                queryClient.invalidateQueries({ queryKey: ['profile'] }),
                refreshMember(),
            ]);
            setStep('done');
            toast({ title: t('verification.success') });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    if (isLoading) {
        return (
            <PageTransition>
                <TopBar title={t('verification.title')} />
                <div className="flex flex-1 items-center justify-center p-6">
                    <Loader2 className="h-8 w-8 animate-spin text-muted-foreground" />
                </div>
            </PageTransition>
        );
    }

    if (isVerified || step === 'done') {
        return (
            <PageTransition>
                <TopBar title={t('verification.title')} />
                <div className="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
                    <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-500/10">
                        <ShieldCheck className="h-8 w-8 text-emerald-600 dark:text-emerald-400" />
                    </div>
                    <VerifiedBadge size="md" className="h-8 w-8" />
                    <p className="text-sm text-muted-foreground">{t('verification.verifiedDesc')}</p>
                    <Button onClick={() => navigate('/profile')}>{t('verification.backToProfile')}</Button>
                </div>
            </PageTransition>
        );
    }

    return (
        <PageTransition>
            <TopBar title={t('verification.title')} />

            <PageScroll className="flex flex-col gap-6 p-6">
                {step === 'intro' && (
                    <>
                        <Card>
                            <CardContent className="space-y-3 p-5">
                                <h2 className="font-semibold">{t('verification.introTitle')}</h2>
                                <p className="text-sm text-muted-foreground">{t('verification.introDesc')}</p>
                                {status?.rejected_at && (
                                    <p className="rounded-lg bg-destructive/10 px-3 py-2 text-sm text-destructive">
                                        {t('verification.rejectedHint')}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                        <Button className="mt-auto w-full" size="lg" onClick={() => void handleStart()} disabled={loading}>
                            {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : t('verification.start')}
                        </Button>
                    </>
                )}

                {step === 'form' && (
                    <>
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('verification.nationalId')}</label>
                            <Input
                                value={nationalId}
                                onChange={(e) => setNationalId(e.target.value.replace(/\D/g, '').slice(0, 10))}
                                inputMode="numeric"
                                placeholder="0123456789"
                                maxLength={10}
                            />
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('verification.birthDate')}</label>
                            <JalaliDatePicker value={birthDate} onChange={setBirthDate} />
                        </div>
                        <Button
                            className="mt-auto w-full"
                            size="lg"
                            onClick={() => void handleSubmit()}
                            disabled={loading || nationalId.length !== 10 || !birthDate}
                        >
                            {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : t('verification.submit')}
                        </Button>
                    </>
                )}
            </PageScroll>
        </PageTransition>
    );
}
