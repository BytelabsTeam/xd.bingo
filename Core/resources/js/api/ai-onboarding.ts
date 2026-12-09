import { api } from '@/lib/api-client';
import type { AiOnboardingStatus } from '@/types/api';

export const aiOnboardingApi = {
    start: () => api.post<AiOnboardingStatus>('/ai-onboarding/start'),

    sendMessage: (message: string, ownTagIds?: number[], lookingFor?: string) =>
        api.post<AiOnboardingStatus>('/ai-onboarding/messages', {
            ...(message.trim() !== '' ? { message } : {}),
            ...(ownTagIds != null && ownTagIds.length > 0 ? { own_tag_ids: ownTagIds } : {}),
            ...(lookingFor != null && lookingFor !== '' ? { looking_for: lookingFor } : {}),
        }),

    status: () => api.get<AiOnboardingStatus>('/ai-onboarding/status'),

    complete: () => api.post<AiOnboardingStatus>('/ai-onboarding/complete'),

    submitMatchFeedback: (candidateId: number, liked: boolean, reason = '') =>
        api.post<AiOnboardingStatus>('/ai-onboarding/match-feedback', {
            candidate_id: candidateId,
            liked,
            reason: reason.trim() || undefined,
        }),

    uploadPhoto: (file: File, isPrimary = false) => {
        const form = new FormData();
        form.append('photo', file);
        if (isPrimary) {
            form.append('is_primary', '1');
        }

        return api.post<{ photo: AiOnboardingStatus['photos'][number]; status: AiOnboardingStatus }>(
            '/ai-onboarding/photos',
            form,
        );
    },

    deletePhoto: (photoId: number) =>
        api.delete<{ status: AiOnboardingStatus }>(`/ai-onboarding/photos/${photoId}`),

    setPrimaryPhoto: (photoId: number) =>
        api.post<{ photo: AiOnboardingStatus['photos'][number]; status: AiOnboardingStatus }>(
            `/ai-onboarding/photos/${photoId}/primary`,
        ),

    skipPhoto: () => api.post<AiOnboardingStatus>('/ai-onboarding/photos/skip'),

    restart: () => api.post<AiOnboardingStatus>('/ai-onboarding/restart'),
};
