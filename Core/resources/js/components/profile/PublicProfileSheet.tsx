import { useEffect, useState } from 'react';
import { Loader2, MessageCircle, ShieldBan, Flag } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { directChatApi } from '@/api/direct-chat';
import { profileApi } from '@/api/profile';
import { profileViewsApi } from '@/api/profileViews';
import { safetyApi } from '@/api/safety';
import { discoveryApi } from '@/api/discovery';
import { LikeMemberButton } from '@/components/likes/LikeMemberButton';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { PublicProfileBody } from '@/components/profile/PublicProfileBody';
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

interface PublicProfileSheetProps {
    userId: number | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onLiked?: () => void;
}

export function PublicProfileSheet({
    userId,
    open,
    onOpenChange,
    onLiked,
}: PublicProfileSheetProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { member, refreshMember } = useAuth();
    const isSelf = member !== null && userId !== null && member.id === userId;
    const [actionLoading, setActionLoading] = useState(false);
    const [messageLoading, setMessageLoading] = useState(false);
    const [messageText, setMessageText] = useState('');
    const [reportOpen, setReportOpen] = useState(false);
    const [reportReason, setReportReason] = useState('');
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);

    const { data: profile, isLoading, isError } = useQuery({
        queryKey: ['public-profile', userId],
        queryFn: () => profileApi.getPublic(userId!),
        enabled: open && userId !== null,
    });

    useEffect(() => {
        if (!open || userId === null || isSelf || !profile) {
            return;
        }

        void profileViewsApi.record(userId).catch(() => {
            // Best-effort: viewing the single profile still works if record fails.
        });
    }, [open, userId, isSelf, profile?.id]);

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
            void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
            onOpenChange(false);
            setMessageText('');
            navigate(`/chat/${message.session_id}`);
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

    const handleBlock = async () => {
        if (!userId) return;
        setActionLoading(true);
        try {
            await safetyApi.block({ blocked_user_id: userId });
            toast({ title: t('safety.blocked') });
            void queryClient.invalidateQueries({ queryKey: ['blocked-members'] });
            void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
            void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
            onOpenChange(false);
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setActionLoading(false);
        }
    };

    const handleReport = async () => {
        if (!userId) return;
        setActionLoading(true);
        try {
            await discoveryApi.report(userId, reportReason.trim() || null);
            toast({ title: t('safety.reported') });
            setReportOpen(false);
            setReportReason('');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setActionLoading(false);
        }
    };

    return (
        <>
            <Dialog open={open && !reportOpen} onOpenChange={onOpenChange}>
                <DialogContent className="max-h-[85dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{t('publicProfile.title')}</DialogTitle>
                        <DialogDescription>{t('publicProfile.description')}</DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <PublicProfileBody
                            profile={profile}
                            loading={isLoading}
                            error={isError}
                            showBio
                        />

                        {profile && !isSelf && (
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
                                    disabled={messageLoading || actionLoading}
                                />
                                <Button
                                    variant="secondary"
                                    onClick={() => void handleSendMessage()}
                                    disabled={
                                        messageLoading ||
                                        actionLoading ||
                                        messageText.trim().length === 0
                                    }
                                >
                                    {messageLoading ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <MessageCircle className="h-4 w-4" />
                                    )}
                                    {t('publicProfile.sendMessage')}
                                </Button>
                                <LikeMemberButton
                                    userId={userId!}
                                    liked={Boolean(profile?.liked)}
                                    onLiked={(info) => {
                                        onLiked?.();
                                        if (info.matched && !info.alreadyChatting) {
                                            onOpenChange(false);
                                        }
                                    }}
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        variant="outline"
                                        onClick={() => void handleBlock()}
                                        disabled={actionLoading}
                                    >
                                        <ShieldBan className="h-4 w-4" />
                                        {t('safety.block')}
                                    </Button>
                                    <Button
                                        variant="outline"
                                        onClick={() => setReportOpen(true)}
                                        disabled={actionLoading}
                                    >
                                        <Flag className="h-4 w-4" />
                                        {t('safety.report')}
                                    </Button>
                                </div>
                            </div>
                        )}
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={reportOpen} onOpenChange={setReportOpen}>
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
                        value={reportReason}
                        onChange={(e) => setReportReason(e.target.value)}
                        maxLength={2000}
                    />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setReportOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={() => void handleReport()} disabled={actionLoading}>
                            {t('safety.reportSubmit')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </>
    );
}
