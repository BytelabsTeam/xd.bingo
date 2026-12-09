import { useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { aiOnboardingApi } from '@/api/ai-onboarding';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';
import type { Member, Profile } from '@/types/api';

interface ProfileTagRestartSectionProps {
    member: Member | null;
    profile: Profile | undefined;
}

function resolveRestartState(member: Member | null, profile: Profile | undefined) {
    const onboardingCompleted = profile?.onboarding_completed ?? member?.onboarding_completed ?? false;
    const restartAvailable =
        profile?.onboarding_tag_restart_available ?? member?.onboarding_tag_restart_available ?? false;
    const restartUsedAt = profile?.onboarding_tag_restart_used_at ?? member?.onboarding_tag_restart_used_at ?? null;

    if (restartAvailable) {
        return { available: true as const, disabledReason: null };
    }

    if (!onboardingCompleted && restartUsedAt) {
        return { available: false as const, disabledReason: 'inProgress' as const };
    }

    if (!onboardingCompleted) {
        return { available: false as const, disabledReason: 'incomplete' as const };
    }

    if (restartUsedAt) {
        return { available: false as const, disabledReason: 'used' as const };
    }

    return { available: false as const, disabledReason: 'unavailable' as const };
}

export function ProfileTagRestartSection({ member, profile }: ProfileTagRestartSectionProps) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { toast } = useToast();
    const { refreshMember } = useAuth();
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    const { available, disabledReason } = resolveRestartState(member, profile);

    const handleConfirm = async () => {
        setLoading(true);
        try {
            await aiOnboardingApi.restart();
            await refreshMember();
            await queryClient.invalidateQueries({ queryKey: ['profile'] });
            setConfirmOpen(false);
            toast({ title: t('profile.tagRestart.success') });
            navigate('/login', { replace: true });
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

    return (
        <>
            <Card>
                <CardContent className="space-y-3 p-5">
                    <div className="flex items-start gap-4">
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted">
                            <RefreshCw className="h-5 w-5 text-foreground" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="font-medium">{t('profile.tagRestart.title')}</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('profile.tagRestart.description')}
                            </p>
                            {disabledReason && (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    {t(`profile.tagRestart.disabled.${disabledReason}`)}
                                </p>
                            )}
                        </div>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        className="w-full gap-2"
                        disabled={!available || loading}
                        onClick={() => setConfirmOpen(true)}
                    >
                        <RefreshCw className={cn('h-4 w-4', loading && 'animate-spin')} />
                        {t('profile.tagRestart.button')}
                    </Button>
                </CardContent>
            </Card>

            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('profile.tagRestart.confirmTitle')}</DialogTitle>
                        <DialogDescription>{t('profile.tagRestart.confirmDescription')}</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmOpen(false)} disabled={loading}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={() => void handleConfirm()} disabled={loading}>
                            {t('profile.tagRestart.confirmAction')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
