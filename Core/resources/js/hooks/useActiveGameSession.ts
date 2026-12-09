import { useQuery, useQueryClient } from '@tanstack/react-query';
import { gamesApi } from '@/api/games';
import { activeGameQueryKey } from '@/lib/chat-game-query';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { getPollingInterval } from '@/lib/utils';
import type { ChatGameSession } from '@/types/api';

export { activeGameQueryKey } from '@/lib/chat-game-query';

export function useActiveGameSession(sessionId: number | null, enabled = true) {
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;

    return useQuery({
        queryKey: sessionId != null ? activeGameQueryKey(sessionId) : ['chat-game-session', 'none'],
        queryFn: () => gamesApi.activeGame(sessionId!),
        enabled: enabled && sessionId != null,
        refetchInterval: () =>
            enabled && sessionId != null && !wsConnected ? getPollingInterval(3000, 10000) : false,
    });
}

export function setActiveGameSessionCache(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    game: ChatGameSession | null,
) {
    queryClient.setQueryData(activeGameQueryKey(sessionId), game);
}
