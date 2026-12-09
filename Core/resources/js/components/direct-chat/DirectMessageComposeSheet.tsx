import { useState } from 'react';
import { Loader2, MessageCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { directChatApi } from '@/api/direct-chat';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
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
import { useAuth } from '@/hooks/useAuth';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

interface DirectMessageComposeSheetProps {
    userId: number | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** When true, target is treated as verified for spend-quote. */
    targetVerified?: boolean;
    /** Navigate to chat after send (default true). */
    navigateOnSend?: boolean;
    onSent?: (sessionId: number) => void;
}

export function DirectMessageComposeSheet({
    userId,
    open,
    onOpenChange,
    navigateOnSend = true,
    onSent,
}: DirectMessageComposeSheetProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const [messageLoading, setMessageLoading] = useState(false);
    const [messageText, setMessageText] = useState('');
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);

    const handleSendMessage = async () => {
        if (!userId) return;
        const body = messageText.trim();
        if (!body) return;

        setMessageLoading(true);
        try {
            const message = await directChatApi.sendMessage({
                target_user_id: userId,
                content_type: 'Text',
                body,
            });
            toast({ title: t('publicProfile.messageSent') });
            await refreshMember();
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
            void queryClient.invalidateQueries({ queryKey: ['chat-session', message.session_id] });
            void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
            onOpenChange(false);
            setMessageText('');
            onSent?.(message.session_id);
            if (navigateOnSend) {
                navigate(`/chat/${message.session_id}`);
            }
        } catch (err) {
            if (isPlanGateError(err)) {
                setPlanGateError(err);
                setPlanGateOpen(true);
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setMessageLoading(false);
        }
    };

    return (
        <>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    onOpenChange(next);
                    if (!next) setMessageText('');
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('directChat.composeTitle')}</DialogTitle>
                        <DialogDescription>{t('directChat.composeDescription')}</DialogDescription>
                    </DialogHeader>
                    <textarea
                        className={cn(
                            'min-h-24 w-full rounded-xl border border-border bg-background px-3 py-2 text-sm',
                            'placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-brand/30',
                        )}
                        placeholder={t('publicProfile.messagePlaceholder')}
                        value={messageText}
                        onChange={(e) => setMessageText(e.target.value)}
                        maxLength={5000}
                        disabled={messageLoading}
                    />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => onOpenChange(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => void handleSendMessage()}
                            disabled={messageLoading || messageText.trim().length === 0}
                        >
                            {messageLoading ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                                <MessageCircle className="h-4 w-4" />
                            )}
                            {t('publicProfile.sendMessage')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </>
    );
}
