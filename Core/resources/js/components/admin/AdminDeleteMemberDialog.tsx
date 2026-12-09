import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { adminMembersApi } from '@/api/admin/members';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

interface AdminDeleteMemberDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    memberId: number | null;
    memberName?: string | null;
    onDeleted?: () => void;
}

export function AdminDeleteMemberDialog({
    open,
    onOpenChange,
    memberId,
    memberName,
    onDeleted,
}: AdminDeleteMemberDialogProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const [reason, setReason] = useState('');
    const [loading, setLoading] = useState(false);

    const close = () => {
        onOpenChange(false);
        setReason('');
    };

    const handleConfirm = async () => {
        if (!memberId || !reason.trim()) return;

        setLoading(true);
        try {
            await adminMembersApi.delete(memberId, { reason: reason.trim() });
            toast({ title: t('admin.memberDetail.deleted') });
            onDeleted?.();
            close();
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('admin.memberDetail.deleteAccount')}</DialogTitle>
                </DialogHeader>

                <p className="text-sm text-muted-foreground">
                    {memberName
                        ? t('admin.memberDetail.deleteConfirmNamed', { name: memberName })
                        : t('admin.memberDetail.deleteConfirm')}
                </p>

                <textarea
                    className={cn(
                        'min-h-[100px] w-full rounded-md border border-input bg-background px-3 py-2 text-sm',
                        'placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    )}
                    placeholder={t('admin.memberDetail.deleteReasonPlaceholder')}
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    maxLength={500}
                />

                <DialogFooter>
                    <Button variant="outline" onClick={close} disabled={loading}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        variant="destructive"
                        onClick={() => void handleConfirm()}
                        disabled={loading || !reason.trim()}
                    >
                        {loading ? t('common.loading') : t('admin.memberDetail.deleteAccount')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
