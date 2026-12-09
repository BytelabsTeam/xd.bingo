import { useQuery } from '@tanstack/react-query';
import { chatApi } from '@/api/chat';
import { matchApi } from '@/api/match';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { getPollingInterval } from '@/lib/utils';

export function useMatchPolling(enabled: boolean) {
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    return useQuery({
        queryKey: ['match-status'],
        queryFn: matchApi.status,
        enabled,
        refetchInterval: () =>
            enabled && !wsConnected ? getPollingInterval(2000, 10000) : false,
    });
}

export function useRecentSessionPolling(enabled: boolean) {
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    return useQuery({
        queryKey: ['chat-active'],
        queryFn: chatApi.getActive,
        enabled,
        refetchInterval: () =>
            enabled && !wsConnected ? getPollingInterval(5000, 15000) : false,
    });
}

/** @deprecated Use useRecentSessionPolling */
export const useActiveSessionPolling = useRecentSessionPolling;
