import { useState } from 'react';
import { ThumbsDown } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';
import { chatApi } from '@/api/chat';
import { Button } from '@/components/ui/button';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';

interface UnmatchMemberButtonProps {
    sessionId: number;
    variant?: 'outline' | 'ghost' | 'destructive';
    size?: 'sm' | 'default';
    onUnmatched?: () => void;
}

export function UnmatchMemberButton({
    sessionId,
    variant = 'outline',
    size = 'sm',
    onUnmatched,
}: UnmatchMemberButtonProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    const handleUnmatch = async () => {
        setLoading(true);
        try {
            await chatApi.unmatchSession(sessionId);
            toast({ title: t('chat.unmatched') });
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            void queryClient.invalidateQueries({ queryKey: ['chat-session', sessionId] });
            void queryClient.invalidateQueries({ queryKey: ['blocked-members'] });
            void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
            void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
            setOpen(false);
            onUnmatched?.();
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
                <ThumbsDown className="h-4 w-4" />
                {t('chat.unmatch')}
            </Button>
            <ConfirmSheet
                open={open}
                onOpenChange={setOpen}
                title={t('chat.unmatchConfirmTitle')}
                description={t('chat.unmatchConfirmDescription')}
                confirmLabel={t('chat.unmatch')}
                cancelLabel={t('common.cancel')}
                onConfirm={() => void handleUnmatch()}
                confirming={loading}
                destructive
            />
        </>
    );
}
