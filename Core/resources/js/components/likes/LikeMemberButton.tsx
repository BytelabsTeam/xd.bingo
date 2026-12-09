import { useState } from 'react';
import { Loader2, ThumbsUp } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { likesApi } from '@/api/likes';
import { AlreadyChattingDialog } from '@/components/likes/AlreadyChattingDialog';
import { PlanGateDialog } from '@/components/plans/PlanGateDialog';
import { Button } from '@/components/ui/button';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';

export interface LikeMemberResultInfo {
    matched: boolean;
    chatSessionId: number | null;
    alreadyChatting: boolean;
}

interface LikeMemberButtonProps {
    userId: number;
    /** From PublicProfile / discovery card `liked` — no separate status probe. */
    liked?: boolean;
    className?: string;
    size?: 'default' | 'sm' | 'lg';
    variant?: 'default' | 'secondary' | 'outline';
    onLiked?: (info: LikeMemberResultInfo) => void;
}

export function LikeMemberButton({
    userId,
    liked = false,
    className,
    size = 'default',
    variant = 'default',
    onLiked,
}: LikeMemberButtonProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const [loading, setLoading] = useState(false);
    const [likedLocally, setLikedLocally] = useState(false);
    const [planGateOpen, setPlanGateOpen] = useState(false);
    const [planGateError, setPlanGateError] = useState<unknown>(null);
    const [alreadyChattingOpen, setAlreadyChattingOpen] = useState(false);
    const [alreadyChattingSessionId, setAlreadyChattingSessionId] = useState<number | null>(null);

    const alreadyLiked = liked || likedLocally;

    const invalidateAfterLike = (deferReceivedList: boolean) => {
        void queryClient.invalidateQueries({ queryKey: ['likes-meta'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['public-profile', userId] });
        void queryClient.invalidateQueries({ queryKey: ['discovery-list'] });
        void queryClient.invalidateQueries({ queryKey: ['ai-match-list'] });
        if (!deferReceivedList) {
            void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
        }
    };

    const handleLike = async () => {
        if (alreadyLiked || loading) return;
        setLoading(true);
        try {
            const result = await likesApi.send(userId);
            const alreadyChatting = Boolean(result.already_chatting && result.chat_session_id);
            setLikedLocally(true);
            toast({
                title: result.matched
                    ? alreadyChatting
                        ? t('likes.alreadyChattingToast')
                        : t('likes.matched')
                    : t('likes.sent'),
            });
            await refreshMember();
            invalidateAfterLike(alreadyChatting);
            const info: LikeMemberResultInfo = {
                matched: result.matched,
                chatSessionId: result.chat_session_id,
                alreadyChatting,
            };
            onLiked?.(info);

            if (alreadyChatting) {
                setAlreadyChattingSessionId(result.chat_session_id);
                setAlreadyChattingOpen(true);
                return;
            }

            if (result.matched && result.chat_session_id) {
                navigate(`/chat/${result.chat_session_id}`);
            }
        } catch (err) {
            const code =
                err && typeof err === 'object' && 'code' in err
                    ? String((err as { code?: string }).code ?? '')
                    : '';
            if (code === 'like.already_liked') {
                setLikedLocally(true);
                invalidateAfterLike(false);
                return;
            }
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
            setLoading(false);
        }
    };

    return (
        <>
            {alreadyLiked ? (
                <Button disabled variant="secondary" size={size} className={className}>
                    <ThumbsUp className="h-4 w-4 fill-current" />
                    {t('likes.alreadyLiked')}
                </Button>
            ) : (
                <Button
                    variant={variant}
                    size={size}
                    className={cn(className)}
                    disabled={loading}
                    onClick={() => void handleLike()}
                >
                    {loading ? (
                        <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                        <ThumbsUp className="h-4 w-4" />
                    )}
                    {t('likes.like')}
                </Button>
            )}

            <AlreadyChattingDialog
                open={alreadyChattingOpen}
                onOpenChange={(open) => {
                    setAlreadyChattingOpen(open);
                    if (!open) {
                        void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
                    }
                }}
                userId={userId}
                chatSessionId={alreadyChattingSessionId}
            />

            <PlanGateDialog open={planGateOpen} onOpenChange={setPlanGateOpen} error={planGateError} />
        </>
    );
}
