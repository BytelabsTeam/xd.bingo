import { useState } from 'react';
import { Flag } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { discoveryApi } from '@/api/discovery';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

interface ReportUserSheetProps {
    userId: number;
    trigger?: React.ReactNode;
    onReported?: () => void;
}

export function ReportUserSheet({ userId, trigger, onReported }: ReportUserSheetProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [loading, setLoading] = useState(false);

    const handleSubmit = async () => {
        setLoading(true);
        try {
            await discoveryApi.report(userId, reason.trim() || null);
            toast({ title: t('safety.reported') });
            setOpen(false);
            setReason('');
            onReported?.();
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
            {trigger ? (
                <button type="button" onClick={() => setOpen(true)} className="contents">
                    {trigger}
                </button>
            ) : (
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    <Flag className="h-4 w-4" />
                    {t('safety.report')}
                </Button>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('safety.reportTitle')}</DialogTitle>
                        <DialogDescription>{t('safety.reportDescription')}</DialogDescription>
                    </DialogHeader>
                    <textarea
                        className={cn(
                            'min-h-24 w-full rounded-xl border border-border bg-background px-3 py-2 text-sm',
                            'placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-brand/30',
                        )}
                        placeholder={t('safety.reportPlaceholder')}
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        maxLength={2000}
                    />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={() => void handleSubmit()} disabled={loading}>
                            {t('safety.reportSubmit')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
