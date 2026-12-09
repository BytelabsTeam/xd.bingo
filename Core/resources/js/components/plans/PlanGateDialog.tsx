import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PlanQuotaExceededApiError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

interface PlanGateDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    error?: unknown;
}

export function PlanGateDialog({ open, onOpenChange, error }: PlanGateDialogProps) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const title =
        error instanceof PlanQuotaExceededApiError
            ? t('errors.plan.quota_exceeded')
            : t('errors.plan.access_denied');

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {error ? resolveApiErrorMessage(error, t) : t('errors.plan.access_denied')}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)}>
                        {t('common.close')}
                    </Button>
                    <Button onClick={() => navigate('/plans')}>{t('nav.plans')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
