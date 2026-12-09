import { useState } from 'react';
import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { directChatApi } from '@/api/direct-chat';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

interface DirectChatAcceptBarProps {
    sessionId: number;
    className?: string;
}

export function DirectChatAcceptBar({ sessionId, className }: DirectChatAcceptBarProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const [loading, setLoading] = useState<'accept' | 'reject' | null>(null);
    const [rejectOpen, setRejectOpen] = useState(false);

    const invalidate = () => {
        void queryClient.invalidateQueries({ queryKey: ['chat-session', sessionId] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
    };

    const handleAccept = async () => {
        setLoading('accept');
        try {
            await directChatApi.accept(sessionId);
            invalidate();
            toast({ title: t('directChat.accepted') });
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setLoading(null);
        }
    };

    const handleReject = async () => {
        setLoading('reject');
        try {
            await directChatApi.reject(sessionId);
            invalidate();
            setRejectOpen(false);
            toast({ title: t('directChat.rejected') });
            navigate('/chat');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(null);
        }
    };

    return (
        <>
            <div
                className={cn(
                    'shrink-0 border-t border-border/80 bg-card/95 px-4 py-3 backdrop-blur-md safe-bottom',
                    className,
                )}
            >
                <p className="mb-3 text-center text-sm text-muted-foreground">
                    {t('directChat.acceptPrompt')}
                </p>
                <div className="grid grid-cols-2 gap-2">
                    <Button
                        variant="outline"
                        disabled={loading !== null}
                        onClick={() => setRejectOpen(true)}
                    >
                        {loading === 'reject' ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : null}
                        {t('directChat.acceptNo')}
                    </Button>
                    <Button
                        disabled={loading !== null}
                        onClick={() => void handleAccept()}
                    >
                        {loading === 'accept' ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : null}
                        {t('directChat.acceptYes')}
                    </Button>
                </div>
            </div>

            <ConfirmSheet
                open={rejectOpen}
                onOpenChange={setRejectOpen}
                title={t('directChat.rejectConfirmTitle')}
                description={t('directChat.rejectConfirmDesc')}
                cancelLabel={t('common.cancel')}
                confirmLabel={t('directChat.acceptNo')}
                destructive
                confirming={loading === 'reject'}
                onConfirm={() => void handleReject()}
            />
        </>
    );
}
