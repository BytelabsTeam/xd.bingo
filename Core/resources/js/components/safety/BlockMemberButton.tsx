import { useState } from 'react';
import { ShieldBan } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';
import { safetyApi } from '@/api/safety';
import { Button } from '@/components/ui/button';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

interface BlockMemberButtonProps {
    userId: number;
    variant?: 'outline' | 'ghost' | 'destructive';
    size?: 'sm' | 'default';
    onBlocked?: () => void;
}

export function BlockMemberButton({
    userId,
    variant = 'outline',
    size = 'sm',
    onBlocked,
}: BlockMemberButtonProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    const handleBlock = async () => {
        setLoading(true);
        try {
            await safetyApi.block({ blocked_user_id: userId });
            toast({ title: t('safety.blocked') });
            void queryClient.invalidateQueries({ queryKey: ['blocked-members'] });
            void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
            setOpen(false);
            onBlocked?.();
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
            <Button variant={variant} size={size} onClick={() => setOpen(true)}>
                <ShieldBan className="h-4 w-4" />
                {t('safety.block')}
            </Button>
            <ConfirmSheet
                open={open}
                onOpenChange={setOpen}
                title={t('safety.blockConfirmTitle')}
                description={t('safety.blockConfirmDescription')}
                confirmLabel={t('safety.block')}
                cancelLabel={t('common.cancel')}
                onConfirm={() => void handleBlock()}
                confirming={loading}
                destructive
            />
        </>
    );
}
