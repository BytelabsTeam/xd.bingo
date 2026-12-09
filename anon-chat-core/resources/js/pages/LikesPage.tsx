import { Loader2, Lock, MessageCircle, Sparkles, ThumbsUp } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { directChatApi } from '@/api/direct-chat';
import { likesApi } from '@/api/likes';
import { AlreadyChattingDialog } from '@/components/likes/AlreadyChattingDialog';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn } from '@/lib/utils';
import type { LikeReceivedItem } from '@/types/api';

export function LikesPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const [busyId, setBusyId] = useState<number | null>(null);
    const [alreadyChattingItem, setAlreadyChattingItem] = useState<LikeReceivedItem | null>(null);

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['likes-received'],
        queryFn: likesApi.received,
    });

    const refreshLikesList = () => {
        void queryClient.invalidateQueries({ queryKey: ['likes-received'] });
        void queryClient.invalidateQueries({ queryKey: ['likes-meta'] });
    };

    const openAlreadyChatting = (item: LikeReceivedItem) => {
        setAlreadyChattingItem(item);
    };

    const handleUnlock = async (item: LikeReceivedItem) => {
        setBusyId(item.like_id);
        try {
            const result = await likesApi.unlock(item.like_id);
            toast({ title: t('likes.unlocked') });
            await refreshMember();

            if (result.item.has_direct_chat && result.item.chat_session_id) {
                // Keep the card until the dialog closes — do not empty the list yet.
                queryClient.setQueryData(['likes-received'], (prev: typeof data) => {
                    if (!prev) {
                        return {
                            items: [result.item],
                        };
                    }
                    return {
                        ...prev,
                        items: prev.items.map((row) =>
                            row.like_id === result.item.like_id ? result.item : row,
                        ),
                    };
                });
                openAlreadyChatting(result.item);
                return;
            }

            refreshLikesList();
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
            setBusyId(null);
        }
    };

    const handleStartChat = async (item: LikeReceivedItem) => {
        if (!item.unlocked || !item.profile.id) return;

        if (item.has_direct_chat && item.chat_session_id) {
            openAlreadyChatting(item);
            return;
        }

        setBusyId(item.like_id);
        try {
            const message = await directChatApi.sendMessage({
                target_user_id: item.profile.id,
                content_type: 'Text',
                body: t('likes.startChatMessage'),
            });
            await refreshMember();
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            refreshLikesList();
            navigate(`/chat/${message.session_id}`);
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
            setBusyId(null);
        }
    };

    return (
        <PageTransition>
            <TopBar title={t('likes.title')} onBack={() => navigate(-1)} />
            <PageScroll className="flex flex-col gap-4 p-4">
                <p className="text-sm text-muted-foreground">{t('likes.description')}</p>

                {isLoading ? (
                    <div className="space-y-3">
                        <Skeleton className="h-24 w-full rounded-xl" />
                        <Skeleton className="h-24 w-full rounded-xl" />
                    </div>
                ) : isError ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-3 p-6">
                            <p className="text-sm text-muted-foreground">{t('common.error')}</p>
                            <Button variant="outline" onClick={() => void refetch()}>
                                {t('common.refresh')}
                            </Button>
                        </CardContent>
                    </Card>
                ) : !data?.items.length ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 p-8 text-center">
                            <ThumbsUp className="h-8 w-8 text-muted-foreground" />
                            <p className="font-medium">{t('likes.empty')}</p>
                            <p className="text-sm text-muted-foreground">{t('likes.emptyHint')}</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {data.items.map((item) => {
                            const locked = !item.unlocked;
                            const name = locked
                                ? t('likes.someone')
                                : (item.profile.display_name ?? t('common.anonymous'));
                            const busy = busyId === item.like_id;
                            const existingChat = item.has_direct_chat && item.chat_session_id != null;

                            return (
                                <Card key={item.like_id} className="overflow-hidden">
                                    <CardContent className="flex items-center gap-3 p-4">
                                        <div
                                            className={cn(
                                                'relative h-14 w-14 shrink-0 overflow-hidden rounded-full bg-muted',
                                                locked && 'blur-sm',
                                            )}
                                        >
                                            {item.profile.avatar_url ? (
                                                <img
                                                    src={item.profile.avatar_url}
                                                    alt=""
                                                    className="h-full w-full object-cover"
                                                />
                                            ) : (
                                                <div className="flex h-full w-full items-center justify-center text-lg font-semibold text-muted-foreground">
                                                    ?
                                                </div>
                                            )}
                                            {locked && (
                                                <div className="absolute inset-0 flex items-center justify-center bg-background/40 backdrop-blur-[2px]">
                                                    <Lock className="h-5 w-5 text-foreground" />
                                                </div>
                                            )}
                                        </div>

                                        <div className="min-w-0 flex-1">
                                            <p className={cn('truncate font-semibold', locked && 'select-none')}>
                                                {name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {locked
                                                    ? t('likes.lockedHint')
                                                    : existingChat
                                                      ? t('likes.alreadyChattingHint')
                                                      : t('likes.unlockedHint')}
                                            </p>
                                        </div>

                                        {locked ? (
                                            <Button
                                                size="sm"
                                                disabled={busy}
                                                onClick={() => void handleUnlock(item)}
                                            >
                                                {busy ? (
                                                    <Loader2 className="h-4 w-4 animate-spin" />
                                                ) : (
                                                    <Sparkles className="h-4 w-4" />
                                                )}
                                                {t('likes.unlock')}
                                            </Button>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                disabled={busy}
                                                onClick={() => void handleStartChat(item)}
                                            >
                                                {busy ? (
                                                    <Loader2 className="h-4 w-4 animate-spin" />
                                                ) : (
                                                    <MessageCircle className="h-4 w-4" />
                                                )}
                                                {existingChat
                                                    ? t('likes.goToExistingChat')
                                                    : t('likes.startChat')}
                                            </Button>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </PageScroll>

            <AlreadyChattingDialog
                open={alreadyChattingItem != null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAlreadyChattingItem(null);
                        refreshLikesList();
                    }
                }}
                userId={alreadyChattingItem?.profile.id ?? null}
                chatSessionId={alreadyChattingItem?.chat_session_id ?? null}
                profile={alreadyChattingItem?.profile ?? null}
            />
        </PageTransition>
    );
}
