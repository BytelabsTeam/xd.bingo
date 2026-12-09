import { useQuery } from '@tanstack/react-query';
import { quizBattleMatchApi } from '@/api/quiz-battle';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { getPollingInterval } from '@/lib/utils';

export function useQuizBattleMatchPolling(enabled: boolean) {
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    return useQuery({
        queryKey: ['quiz-battle-match-status'],
        queryFn: quizBattleMatchApi.status,
        enabled,
        refetchInterval: () =>
            enabled && !wsConnected ? getPollingInterval(2000, 10000) : false,
    });
}
