import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminBetaUsersApi } from '@/api/admin/betaUsers';
import {
    AdminMemberPickerValue,
    AdminMemberSearchMultiSelect,
} from '@/components/admin/AdminMemberSearchMultiSelect';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

type AdminBetaUsersDialogProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

export function AdminBetaUsersDialog({ open, onOpenChange }: AdminBetaUsersDialogProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [selection, setSelection] = useState<AdminMemberPickerValue[] | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const { data, isLoading } = useQuery({
        queryKey: ['admin-beta-users'],
        queryFn: () => adminBetaUsersApi.list({ per_page: 100 }),
        enabled: open,
    });

    useEffect(() => {
        if (!open) {
            setSelection(null);
            return;
        }

        if (data?.data) {
            setSelection(
                data.data.map((member) => ({
                    id: member.id,
                    display_name: member.display_name,
                    verification_status: member.verification_status,
                })),
            );
        }
    }, [open, data]);

    const members = selection ?? [];

    const handleSave = async () => {
        setSubmitting(true);
        try {
            await adminBetaUsersApi.sync(members.map((member) => member.id));
            toast({ title: t('admin.betaUsers.saved') });
            void queryClient.invalidateQueries({ queryKey: ['admin-beta-users'] });
            onOpenChange(false);
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('admin.betaUsers.title')}</DialogTitle>
                    <DialogDescription>{t('admin.betaUsers.cardHint')}</DialogDescription>
                </DialogHeader>

                <div className="space-y-4 py-2">
                    {isLoading && selection === null ? (
                        <div className="space-y-3">
                            <Skeleton className="h-10 w-full" />
                            <Skeleton className="h-24 w-full" />
                        </div>
                    ) : (
                        <AdminMemberSearchMultiSelect
                            value={members}
                            onChange={setSelection}
                            disabled={submitting}
                        />
                    )}
                </div>

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={submitting}>
                        {t('common.cancel')}
                    </Button>
                    <Button onClick={() => void handleSave()} disabled={submitting || selection === null}>
                        {submitting ? t('common.saving') : t('common.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
