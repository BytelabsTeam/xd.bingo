import { api } from '@/lib/api-client';
import type { AccountDeletionQuestionType } from '@/api/accountDeletion';

export interface AdminAccountDeletionOption {
    id?: number;
    label_fa: string;
    sort_order: number;
    is_active: boolean;
}

export interface AdminAccountDeletionQuestion {
    id: number;
    prompt_fa: string;
    type: AccountDeletionQuestionType;
    sort_order: number;
    is_active: boolean;
    scale_min: number | null;
    scale_max: number | null;
    options: AdminAccountDeletionOption[];
    created_at: string | null;
    updated_at: string | null;
}

export interface AdminAccountDeletionAnalytics {
    total_deletions: number;
    from: string | null;
    to: string | null;
    questions: Array<{
        question_id: number | null;
        prompt_fa: string;
        type: AccountDeletionQuestionType;
        answer_count: number;
        options?: Array<{ label_fa: string; count: number }>;
        scale_distribution?: Array<{ value: number; count: number }>;
        free_text_count?: number;
    }>;
    recent_free_text: Array<{
        event_id: number;
        question_id: number | null;
        prompt_fa: string;
        free_text: string;
        created_at: string | null;
    }>;
}

export type AdminAccountDeletionQuestionPayload = {
    prompt_fa: string;
    type: AccountDeletionQuestionType;
    sort_order?: number;
    is_active?: boolean;
    scale_min?: number | null;
    scale_max?: number | null;
    options?: AdminAccountDeletionOption[];
};

export const adminAccountDeletionApi = {
    listQuestions: () =>
        api.get<{ data: AdminAccountDeletionQuestion[] }>('/admin/account-deletion/questions'),

    createQuestion: (payload: AdminAccountDeletionQuestionPayload) =>
        api.post<AdminAccountDeletionQuestion>('/admin/account-deletion/questions', payload),

    updateQuestion: (id: number, payload: Partial<AdminAccountDeletionQuestionPayload>) =>
        api.put<AdminAccountDeletionQuestion>(`/admin/account-deletion/questions/${id}`, payload),

    deleteQuestion: (id: number) =>
        api.delete<{ deleted: boolean }>(`/admin/account-deletion/questions/${id}`),

    reorderQuestions: (items: Array<{ id: number; sort_order: number }>) =>
        api.post<{ data: AdminAccountDeletionQuestion[] }>(
            '/admin/account-deletion/questions/reorder',
            { items },
        ),

    analytics: (params?: { from?: string; to?: string }) => {
        const query = new URLSearchParams();
        if (params?.from) query.set('from', params.from);
        if (params?.to) query.set('to', params.to);
        const qs = query.toString();
        return api.get<AdminAccountDeletionAnalytics>(
            `/admin/account-deletion/analytics${qs ? `?${qs}` : ''}`,
        );
    },
};
