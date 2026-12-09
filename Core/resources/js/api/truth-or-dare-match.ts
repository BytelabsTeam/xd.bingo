import { api } from '@/lib/api-client';
import type { TruthOrDareMatchStatus, TruthOrDareMode } from '@/types/api';

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

export const truthOrDareMatchApi = {
    join: (mode: TruthOrDareMode) =>
        api
            .post<TruthOrDareMatchStatus | { data: TruthOrDareMatchStatus }>(
                '/truth-or-dare-match/join',
                { mode },
            )
            .then(unwrapData),

    leave: () =>
        api
            .post<TruthOrDareMatchStatus | { data: TruthOrDareMatchStatus }>(
                '/truth-or-dare-match/leave',
            )
            .then(unwrapData),

    status: () =>
        api
            .get<TruthOrDareMatchStatus | { data: TruthOrDareMatchStatus }>(
                '/truth-or-dare-match/status',
            )
            .then(unwrapData),
};
