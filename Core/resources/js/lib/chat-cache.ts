import type { QueryClient } from '@tanstack/react-query';
import type { ChatSession, RandomMatchStatus } from '@/types/api';

export const emptyMatchStatus: RandomMatchStatus = {
    state: 'none',
    queue: null,
    session: null,
};

export function matchStatusSessionToActive(
    session: NonNullable<RandomMatchStatus['session']>,
): ChatSession {
    return {
        id: session.id,
        product_line: 'RandomMatch',
        status: session.status,
        started_at: null,
        ended_at: null,
        partner: session.partner,
    };
}

export function seedActiveSessionFromMatch(
    queryClient: QueryClient,
    session: RandomMatchStatus['session'],
): void {
    if (!session) return;
    queryClient.setQueryData(['chat-active'], matchStatusSessionToActive(session));
}

export function resetActiveChatQueries(queryClient: QueryClient): void {
    queryClient.setQueryData(['chat-active'], null);
    queryClient.setQueryData(['match-status'], emptyMatchStatus);
}
