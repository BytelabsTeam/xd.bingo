import { useState, useMemo, useEffect } from 'react';
import { Heart, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { chatApi } from '@/api/chat';
import { ChatInboxList } from '@/components/chat/ChatInboxList';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { useToast } from '@/components/ui/toast';
import { resolveChatConnectionSubtitle, resolveChatHubSyncing } from '@/lib/chat-connection-status';
import { schedulePartnerPresenceExpiry } from '@/lib/chat-partner-presence-expiry';
import { loadInboxSnapshot, upsertInboxItems } from '@/lib/chat-message-store';
import { getPollingInterval } from '@/lib/utils';
import type { ChatInboxItem } from '@/types/api';

export function ChatHubPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { toast } = useToast();
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;
    const connectionState = realtime?.connectionState ?? 'disconnected';
    const [cachedInbox, setCachedInbox] = useState<{ data: ChatInboxItem[] } | undefined>(
        undefined,
    );

    useEffect(() => {
        void loadInboxSnapshot().then((items) => {
            if (items.length > 0) {
                setCachedInbox({ data: items });
            }
        });
    }, []);

    const { data: inbox, isLoading, isFetching, refetch } = useQuery({
        queryKey: ['chat-sessions'],
        queryFn: async () => {
            const page = await chatApi.listSessionsPreferWs({}, wsConnected);
            await upsertInboxItems(page.data);
            return page;
        },
        placeholderData: cachedInbox,
        refetchInterval: wsConnected ? false : getPollingInterval(5000, 15000),
        staleTime: wsConnected ? Infinity : 30_000,
        refetchOnWindowFocus: !wsConnected,
    });

    const [pinBusyId, setPinBusyId] = useState<number | null>(null);
    const [muteBusyId, setMuteBusyId] = useState<number | null>(null);

    const pinMutation = useMutation({
        mutationFn: async (item: ChatInboxItem) => {
            setPinBusyId(item.session_id);
            if (item.is_pinned) {
                return chatApi.unpinSession(item.session_id);
            }
            return chatApi.pinSession(item.session_id);
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        },
        onError: () => {
            toast({ title: t('common.error'), variant: 'destructive' });
        },
        onSettled: () => setPinBusyId(null),
    });

    const muteMutation = useMutation({
        mutationFn: async (item: ChatInboxItem) => {
            setMuteBusyId(item.session_id);
            if (item.is_muted) {
                return chatApi.unmuteSession(item.session_id);
            }
            return chatApi.muteSession(item.session_id);
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        },
        onError: () => {
            toast({ title: t('common.error'), variant: 'destructive' });
        },
        onSettled: () => setMuteBusyId(null),
    });

    const items = inbox?.data ?? [];

    useEffect(() => {
        for (const item of items) {
            if (item.partner.id && item.partner.presence) {
                schedulePartnerPresenceExpiry(queryClient, item.partner.id, item.partner.presence);
            }
        }
    }, [items, queryClient]);

    const hubTitle = useMemo(
        () =>
            resolveChatConnectionSubtitle({
                connectionState,
                isSyncing: resolveChatHubSyncing({ isLoading, itemCount: items.length }),
                steadySubtitle: t('nav.match'),
                t,
            }),
        [connectionState, isLoading, items.length, t],
    );

    return (
        <PageTransition>
            <TopBar
                title={hubTitle}
                trailing={
                    <Button
                        variant="ghost"
                        size="sm"
                        className="text-xs"
                        disabled={isFetching}
                        onClick={() => void refetch()}
                    >
                        {t('common.refresh')}
                    </Button>
                }
            />

            <PageScroll className="flex flex-col gap-4 p-4 pb-6">
                <div className="grid grid-cols-2 gap-2">
                    <Button
                        size="lg"
                        className="w-full gap-2 shadow-md shadow-brand/20"
                        onClick={() => navigate('/chat/random')}
                    >
                        <Sparkles className="h-5 w-5" />
                        {t('chat.hub.startRandom')}
                    </Button>
                    <Button
                        size="lg"
                        variant="secondary"
                        className="w-full gap-2"
                        onClick={() => navigate('/tag-match')}
                    >
                        <Heart className="h-5 w-5" />
                        {t('home.tagPairMatch')}
                    </Button>
                </div>

                <ChatInboxList
                    items={items}
                    isLoading={isLoading && items.length === 0}
                    pinBusyId={pinBusyId}
                    onPinToggle={(item) => pinMutation.mutate(item)}
                    muteBusyId={muteBusyId}
                    onMuteToggle={(item) => muteMutation.mutate(item)}
                />
            </PageScroll>
        </PageTransition>
    );
}
