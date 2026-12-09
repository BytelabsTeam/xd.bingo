import { api } from '@/lib/api-client';
import type {
    ChatGameSession,
    GamesCatalog,
    TruthOrDareCategory,
    TruthOrDareGameAction,
    TruthOrDareMode,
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

export const gamesApi = {
    catalog: async (): Promise<GamesCatalog> =>
        unwrapData(await api.get<GamesCatalog | { data: GamesCatalog }>('/games')),

    categories: async (): Promise<TruthOrDareCategory[]> =>
        unwrapList(
            await api.get<TruthOrDareCategory[] | { data: TruthOrDareCategory[] }>(
                '/games/truth-or-dare/categories',
            ),
        ),

    activeGame: async (sessionId: number): Promise<ChatGameSession | null> => {
        const response = await api.get<ChatGameSession | null | { data: ChatGameSession | null }>(
            `/chat/sessions/${sessionId}/games/active`,
        );
        return unwrapData(response);
    },

    start: (sessionId: number, mode: TruthOrDareMode) =>
        api
            .post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/truth-or-dare/start`,
                { mode },
            )
            .then(unwrapData),

    action: (sessionId: number, action: TruthOrDareGameAction, categoryCode?: string) =>
        api
            .post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/truth-or-dare/action`,
                {
                    action,
                    ...(categoryCode ? { category_code: categoryCode } : {}),
                },
            )
            .then(unwrapData),

    end: (sessionId: number) =>
        api
            .post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/truth-or-dare/end`,
            )
            .then(unwrapData),

    aiGenerateQuestion: (sessionId: number) =>
        api
            .post<ChatGameSession | { data: ChatGameSession }>(
                `/chat/sessions/${sessionId}/games/truth-or-dare/ai-generate-question`,
            )
            .then(unwrapData),
};
