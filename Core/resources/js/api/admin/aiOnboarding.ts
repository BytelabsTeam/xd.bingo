import { api } from '@/lib/api-client';
import type {
    AiOnboardingDefaultsResponse,
    AiOnboardingPreviewResponse,
    AiOnboardingStep,
    AiOnboardingSystemPrompts,
    AiOnboardingSystemPromptType,
    TagAssignmentType,
    TagType,
} from '@/types/admin';

interface Envelope<T> {
    data: T;
}

export interface UpdateStepPayload {
    tag_type?: TagType | null;
    tag_types?: TagType[] | null;
    assignment_type?: TagAssignmentType | null;
    title?: AiOnboardingStep['title'];
    prompts?: AiOnboardingStep['prompts'];
    hardcoded_messages?: AiOnboardingStep['hardcoded_messages'];
    extraction_config?: AiOnboardingStep['extraction_config'];
}

export interface PreviewPayload {
    step_key: string;
    locale?: 'fa' | 'en';
    field?: string;
    sample_display_name?: string;
    sample_estimate?: number;
}

export const adminAiOnboardingApi = {
    listSteps: async (): Promise<AiOnboardingStep[]> =>
        (await api.get<Envelope<AiOnboardingStep[]>>('/admin/ai-onboarding/steps')).data,

    updateStep: async (id: number, body: UpdateStepPayload): Promise<AiOnboardingStep> =>
        (await api.put<Envelope<AiOnboardingStep>>(`/admin/ai-onboarding/steps/${id}`, body)).data,

    getSystemPrompts: () => api.get<AiOnboardingSystemPrompts>('/admin/ai-onboarding/system-prompts'),

    getDefaults: () => api.get<AiOnboardingDefaultsResponse>('/admin/ai-onboarding/defaults'),

    updateSystemPrompts: (body: Partial<Record<AiOnboardingSystemPromptType, string | null>>) =>
        api.put<AiOnboardingSystemPrompts>('/admin/ai-onboarding/system-prompts', body),

    preview: (body: PreviewPayload) =>
        api.post<AiOnboardingPreviewResponse>('/admin/ai-onboarding/preview', body),
};
