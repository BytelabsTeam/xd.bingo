import { api } from '@/lib/api-client';
import type {
    AdminTruthOrDareCategory,
    AdminTruthOrDareImportResult,
    AdminTruthOrDareQuestion,
    AdminTruthOrDareQuestionRequest,
} from '@/types/admin';
import type { Paginated } from '@/types/api';

function unwrapList<T>(response: T[] | { data: T[] }): T[] {
    if (Array.isArray(response)) {
        return response;
    }
    return response?.data ?? [];
}

function unwrapData<T>(response: T | { data: T }): T {
    if (response && typeof response === 'object' && 'data' in response) {
        return (response as { data: T }).data;
    }
    return response as T;
}

export const adminTruthOrDareApi = {
    categories: async (): Promise<AdminTruthOrDareCategory[]> =>
        unwrapList(
            await api.get<AdminTruthOrDareCategory[] | { data: AdminTruthOrDareCategory[] }>(
                '/admin/truth-or-dare/categories',
            ),
        ),

    updateCategory: (categoryId: number, body: Partial<AdminTruthOrDareCategory>) =>
        api
            .put<AdminTruthOrDareCategory | { data: AdminTruthOrDareCategory }>(
                `/admin/truth-or-dare/categories/${categoryId}`,
                body,
            )
            .then(unwrapData),

    questions: (params?: { category_id?: number; search?: string; page?: number }) =>
        api.get<Paginated<AdminTruthOrDareQuestion>>('/admin/truth-or-dare/questions', params),

    createQuestion: (body: AdminTruthOrDareQuestionRequest) =>
        api
            .post<AdminTruthOrDareQuestion | { data: AdminTruthOrDareQuestion }>(
                '/admin/truth-or-dare/questions',
                body,
            )
            .then(unwrapData),

    updateQuestion: (questionId: number, body: Partial<AdminTruthOrDareQuestionRequest>) =>
        api
            .put<AdminTruthOrDareQuestion | { data: AdminTruthOrDareQuestion }>(
                `/admin/truth-or-dare/questions/${questionId}`,
                body,
            )
            .then(unwrapData),

    deleteQuestion: (questionId: number) =>
        api
            .delete<{ deleted: boolean } | { data: { deleted: boolean } }>(
                `/admin/truth-or-dare/questions/${questionId}`,
            )
            .then(unwrapData),

    importQuestions: (rows: AdminTruthOrDareQuestionRequest[]) =>
        api
            .post<AdminTruthOrDareImportResult | { data: AdminTruthOrDareImportResult }>(
                '/admin/truth-or-dare/questions/import',
                { rows },
            )
            .then(unwrapData),
};
