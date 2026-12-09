import { useState } from 'react';
import { Loader2, Lock, MessageCircle, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { aiMatchApi } from '@/api/ai-match';
import { directChatApi } from '@/api/direct-chat';
import { LikeMemberButton } from '@/components/likes/LikeMemberButton';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { PublicProfileBody } from '@/components/profile/PublicProfileBody';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';
import type { AiMatchListItem } from '@/types/api';

interface AiMatchProfileSheetProps {
    userId: number | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onUnlocked?: () => void;
}

export function AiMatchProfileSheet({
    userId,
    open,
    onOpenChange,
    onUnlocked,
}: AiMatchProfileSheetProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { member, refreshMember } = useAuth();
    const isSelf = member !== null && userId !== null && member.id === userId;
    const [unlockLoading, setUnlockLoading] = useState(false);
    const [messageLoading, setMessageLoading] = useState(false);
    const [messageText, setMessageText] = useState('');
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);

    const { data: profile, isLoading, isError, refetch } = useQuery({
        queryKey: ['ai-match-profile', userId],
        queryFn: () => aiMatchApi.getProfile(userId!),
        enabled: open && userId !== null,
    });

    const canInteract = profile?.context === 'AiMatchUnlocked' || profile?.ai_match?.photo_visible === true;

    const handleUnlock = async () => {
        if (!userId) return;
        setUnlockLoading(true);
        try {
            await aiMatchApi.unlock(userId);
            toast({ title: t('aiMatch.unlocked') });
            await refreshMember();
            void queryClient.invalidateQueries({ queryKey: ['ai-match-list'] });
            void queryClient.invalidateQueries({ queryKey: ['ai-match-profile', userId] });
            onUnlocked?.();
            void refetch();
        } catch (err) {
            if (isPlanGateError(err)) {
                setPlanGateError(err);
                setPlanGateOpen(true);
            } else {
                toast({
                    title: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setUnlockLoading(false);
        }
    };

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
            onOpenChange(false);
            setMessageText('');
            navigate(`/chat/${message.session_id}`);
        } catch (err) {
            if (isPlanGateError(err)) {
                setPlanGateError(err);
                setPlanGateOpen(true);
            } else {
                toast({
                    title: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setMessageLoading(false);
        }
    };

    return (
        <>
            <Dialog open={open} onOpenChange={onOpenChange}>
                <DialogContent className="max-h-[85dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('aiMatch.profileTitle')}</DialogTitle>
                        <DialogDescription>{t('aiMatch.profileDescription')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <PublicProfileBody
                            profile={profile as AiMatchListItem | undefined}
                            loading={isLoading}
                            error={isError}
                            showBio
                        />

                        {profile?.context === 'AiMatchList' && !isSelf && (
                            <div className="rounded-xl border border-dashed border-border bg-muted/30 p-4 text-center">
                                <Lock className="mx-auto mb-2 h-6 w-6 text-muted-foreground" />
                                <p className="text-sm text-muted-foreground">{t('aiMatch.unlockPrompt')}</p>
                                <Button
                                    className="mt-3"
                                    onClick={() => void handleUnlock()}
                                    disabled={unlockLoading}
                                >
                                    {unlockLoading ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <Sparkles className="h-4 w-4" />
                                    )}
                                    {t('aiMatch.unlockProfile')}
                                </Button>
                            </div>
                        )}

                        {profile && !isSelf && userId !== null && (
                            <LikeMemberButton
                                userId={userId}
                                liked={Boolean(profile.liked)}
                                className="w-full"
                                onLiked={(info) => {
                                    if (info.matched && !info.alreadyChatting) {
                                        onOpenChange(false);
                                    }
                                }}
                            />
                        )}

                        {canInteract && profile && !isSelf && (
                            <div className="flex flex-col gap-2">
                                <textarea
                                    className={cn(
                                        'min-h-20 w-full rounded-xl border border-border bg-background px-3 py-2 text-sm',
                                        'placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-brand/30',
                                    )}
                                    placeholder={t('publicProfile.messagePlaceholder')}
                                    value={messageText}
                                    onChange={(e) => setMessageText(e.target.value)}
                                    maxLength={5000}
                                    disabled={messageLoading}
                                />
                                <Button
                                    variant="secondary"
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
                            </div>
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </>
    );
}
