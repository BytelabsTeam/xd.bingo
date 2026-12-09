import { api } from '@/lib/api-client';

export interface AdminQuizBattleCategory {
    id: number;
    slug: string;
    title_fa: string;
    sort_order: number;
    is_active: boolean;
    questions_count?: number | null;
}

export interface AdminQuizBattleQuestion {
    id: number;
    category_id: number;
    prompt_fa: string;
    options: Record<string, string>;
    correct_option_key: string;
    is_active: boolean;
    category?: { id: number; slug: string; title_fa: string };
}

export const adminQuizBattleApi = {
    categories: () =>
        api.get<{ data: AdminQuizBattleCategory[] } | AdminQuizBattleCategory[]>(
            '/admin/quiz-battle/categories',
        ),

    storeCategory: (payload: Partial<AdminQuizBattleCategory>) =>
        api.post('/admin/quiz-battle/categories', payload),

    updateCategory: (id: number, payload: Partial<AdminQuizBattleCategory>) =>
        api.put(`/admin/quiz-battle/categories/${id}`, payload),

    questions: (params?: { category_id?: number; search?: string }) =>
        api.get('/admin/quiz-battle/questions', { params }),

    storeQuestion: (payload: Record<string, unknown>) =>
        api.post('/admin/quiz-battle/questions', payload),

    updateQuestion: (id: number, payload: Record<string, unknown>) =>
        api.put(`/admin/quiz-battle/questions/${id}`, payload),

    destroyQuestion: (id: number) => api.delete(`/admin/quiz-battle/questions/${id}`),

    import: (rows: Record<string, unknown>[]) =>
        api.post('/admin/quiz-battle/questions/import', { rows }),

    feedback: (questionId?: number) =>
        api.get('/admin/quiz-battle/feedback', {
            params: questionId ? { question_id: questionId } : undefined,
        }),
};
