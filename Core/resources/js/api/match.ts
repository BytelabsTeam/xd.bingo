import { api } from '@/lib/api-client';
import type {
    RandomMatchJoinRequest,
    RandomMatchJoinResult,
    RandomMatchStatus,
} from '@/types/api';

export const matchApi = {
    join: (data: RandomMatchJoinRequest) =>
        api.post<RandomMatchJoinResult>('/random-match/join', data),

    leave: () => api.post<RandomMatchStatus>('/random-match/leave'),

    status: () => api.get<RandomMatchStatus>('/random-match/status'),

    reveal: (sessionId: number) =>
        api.post<RandomMatchStatus>('/random-match/reveal', { session_id: sessionId }),
};
