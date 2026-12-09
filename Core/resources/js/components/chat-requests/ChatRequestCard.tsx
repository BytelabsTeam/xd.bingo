import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { chatRequestsApi } from '@/api/chat-requests';
import { profileApi } from '@/api/profile';
import { Badge } from '@/components/ui/badge';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import { chatRequestDestinationPath } from '@/lib/chat-request-navigation';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { cn, formatDateTime } from '@/lib/utils';
import { useLocale } from '@/hooks/useLocale';
import type { ChatRequest } from '@/types/api';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';

interface ChatRequestCardProps {
    request: ChatRequest;
    tab: 'incoming' | 'outgoing';
    highlighted?: boolean;
}

export function ChatRequestCard({ request, tab, highlighted = false }: ChatRequestCardProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [loading, setLoading] = useState(false);

    const otherUserId = tab === 'incoming' ? request.initiator_id : request.recipient_id;
    const destinationPath = chatRequestDestinationPath(request);
    const isOpenable = destinationPath != null;

    const { data: profile } = useQuery({
        queryKey: ['public-profile', otherUserId],
        queryFn: () => profileApi.getPublic(otherUserId),
    });

    const invalidate = () => {
        void queryClient.invalidateQueries({ queryKey: ['chat-requests-incoming'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-requests-outgoing'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-requests-pending'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    };

    const handleCardClick = () => {
        if (destinationPath) {
            navigate(destinationPath);
        }
    };

    const handleAction = async (action: 'accept' | 'reject' | 'cancel') => {
        setLoading(true);
        try {
            let result: ChatRequest;
            if (action === 'accept') result = await chatRequestsApi.accept(request.id);
            else if (action === 'reject') result = await chatRequestsApi.reject(request.id);
            else result = await chatRequestsApi.cancel(request.id);

            invalidate();
            toast({
                title:
                    action === 'accept'
                        ? t('requests.accepted')
                        : action === 'reject'
                          ? t('requests.rejected')
                          : t('requests.cancelled'),
            });

            if (action === 'accept') {
                const path = chatRequestDestinationPath(result);
                if (path) {
                    navigate(path);
                }
            }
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
            setLoading(false);
        }
    };

    const statusVariant =
        request.status === 'Accepted'
            ? 'success'
            : request.status === 'Pending' || request.status === 'Waiting'
              ? 'default'
              : 'secondary';

    const showExpiresAt =
        tab === 'outgoing' &&
        request.status === 'Pending' &&
        request.expires_at;

    return (
        <Card
            className={cn(
                highlighted && 'border-brand/30 bg-brand/5',
                isOpenable && 'cursor-pointer transition-colors hover:border-brand/40 hover:bg-muted/30',
            )}
            onClick={isOpenable ? handleCardClick : undefined}
            onKeyDown={
                isOpenable
                    ? (event) => {
                          if (event.key === 'Enter' || event.key === ' ') {
                              event.preventDefault();
                              handleCardClick();
                          }
                      }
                    : undefined
            }
            role={isOpenable ? 'button' : undefined}
            tabIndex={isOpenable ? 0 : undefined}
        >
            <CardContent className="space-y-3 p-4">
                <div className="flex items-start justify-between gap-3">
                    <div>
                        <UserDisplayName
                            verified={isVerifiedMember(profile?.verification_status)}
                            className="font-semibold"
                        >
                            {profile?.display_name ?? t('discover.anonymousName')}
                        </UserDisplayName>
                        <p className="text-xs text-muted-foreground">
                            {request.created_at
                                ? formatDateTime(request.created_at, locale)
                                : ''}
                        </p>
                        {showExpiresAt && (
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {t('requests.expiresAt', {
                                    date: formatDateTime(request.expires_at!, locale),
                                })}
                            </p>
                        )}
                    </div>
                    <Badge variant={statusVariant}>{t(`requests.status.${request.status}`)}</Badge>
                </div>

                {tab === 'incoming' && request.status === 'Waiting' && (
                    <p className="text-xs text-muted-foreground">{t('requests.waitingHint')}</p>
                )}

                {isOpenable && (
                    <Button
                        variant="default"
                        size="sm"
                        className="w-full"
                        onClick={(event) => {
                            event.stopPropagation();
                            if (destinationPath) {
                                navigate(destinationPath);
                            }
                        }}
                    >
                        {t('requests.openChat')}
                    </Button>
                )}

                {tab === 'incoming' && request.status === 'Pending' && (
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            size="sm"
                            onClick={(event) => {
                                event.stopPropagation();
                                void handleAction('accept');
                            }}
                            disabled={loading}
                        >
                            {loading ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                                t('requests.accept')
                            )}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={(event) => {
                                event.stopPropagation();
                                void handleAction('reject');
                            }}
                            disabled={loading}
                        >
                            {t('requests.reject')}
                        </Button>
                    </div>
                )}

                {tab === 'outgoing' &&
                    (request.status === 'Pending' || request.status === 'Waiting') && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="w-full"
                            onClick={(event) => {
                                event.stopPropagation();
                                void handleAction('cancel');
                            }}
                            disabled={loading}
                        >
                            {t('requests.cancel')}
                        </Button>
                    )}
            </CardContent>
        </Card>
    );
}
