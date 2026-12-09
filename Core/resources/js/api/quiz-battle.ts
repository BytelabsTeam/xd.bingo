import { api } from '@/lib/api-client';
import type {
    ChatGameSession,
    Gender,
    QuizBattleFeedbackVote,
    QuizBattleGameAction,
    QuizBattleMatchStatus,
} from '@/types/api';

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

function unwrapList<T>(response: T[] | { data: T[] }): T[] {
    if (Array.isArray(response)) {
        return response;
    }
    return response?.data ?? [];
}

export const quizBattleMatchApi = {
    join: (opponentGender: Extract<Gender, 'Male' | 'Female'>) =>
        api.post<QuizBattleMatchStatus>('/quiz-battle-match/join', {
            opponent_gender: opponentGender,
        }),

    leave: () => api.post<QuizBattleMatchStatus>('/quiz-battle-match/leave'),

    status: () => api.get<QuizBattleMatchStatus>('/quiz-battle-match/status'),
};

export const quizBattleApi = {
    sessions: async (): Promise<ChatGameSession[]> =>
        unwrapList(
            await api.get<ChatGameSession[] | { data: ChatGameSession[] }>('/games/quiz-battle/sessions'),
        ),

    show: async (gameSessionId: number): Promise<ChatGameSession> =>
        unwrapData(
            await api.get<ChatGameSession | { data: ChatGameSession }>(
                `/games/quiz-battle/sessions/${gameSessionId}`,
            ),
        ),

    start: async (sessionId: number): Promise<ChatGameSession> =>
        unwrapData(
            await api.post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/quiz-battle/start`,
            ),
        ),

    action: async (
        sessionId: number,
        action: QuizBattleGameAction,
        payload: {
            category_id?: number;
            option_key?: string;
            vote?: QuizBattleFeedbackVote;
        } = {},
    ): Promise<ChatGameSession> =>
        unwrapData(
            await api.post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/quiz-battle/action`,
                { action, ...payload },
            ),
        ),

    actionByGame: async (
        gameSessionId: number,
        action: QuizBattleGameAction,
        payload: {
            category_id?: number;
            option_key?: string;
            vote?: QuizBattleFeedbackVote;
        } = {},
    ): Promise<ChatGameSession> =>
        unwrapData(
            await api.post<ChatGameSession | { data: ChatGameSession }>(
                `/games/quiz-battle/sessions/${gameSessionId}/action`,
                { action, ...payload },
            ),
        ),
};
