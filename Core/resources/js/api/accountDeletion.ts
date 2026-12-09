import { api } from '@/lib/api-client';

export type AccountDeletionQuestionType =
    | 'SingleChoice'
    | 'MultiChoice'
    | 'FreeText'
    | 'Scale';

export interface AccountDeletionOption {
    id: number;
    label_fa: string;
    sort_order: number;
}

export interface AccountDeletionQuestion {
    id: number;
    prompt_fa: string;
    type: AccountDeletionQuestionType;
    sort_order: number;
    scale_min: number | null;
    scale_max: number | null;
    options: AccountDeletionOption[];
}

export interface AccountDeletionSurvey {
    confirmation_phrase: string;
    questions: AccountDeletionQuestion[];
}

export interface AccountDeletionAnswerPayload {
    question_id: number;
    option_ids?: number[];
    free_text?: string | null;
    scale_value?: number | null;
}

export const accountDeletionApi = {
    survey: () => api.get<AccountDeletionSurvey>('/account/deletion-survey'),

    delete: (payload: { confirmation: string; answers: AccountDeletionAnswerPayload[] }) =>
        api.post<{
            account_status: string;
            deleted_at: string | null;
            deletion_reason: string | null;
        }>('/account/delete', payload),
};
