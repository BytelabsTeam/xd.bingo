import { useQuery } from '@tanstack/react-query';
import { truthOrDareMatchApi } from '@/api/truth-or-dare-match';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { getPollingInterval } from '@/lib/utils';

export function useTruthOrDareMatchPolling(enabled: boolean) {
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    return useQuery({
        queryKey: ['truth-or-dare-match-status'],
        queryFn: truthOrDareMatchApi.status,
        enabled,
        refetchInterval: () =>
            enabled && !wsConnected ? getPollingInterval(2000, 10000) : false,
    });
}
