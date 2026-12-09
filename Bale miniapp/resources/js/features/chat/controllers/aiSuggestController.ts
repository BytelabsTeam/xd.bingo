import { chatApi } from '../api';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { ApiError } from '@/platform/api/client';

export async function fetchAiSuggestReply(sessionId: number): Promise<string> {
    if (!Number.isFinite(sessionId) || sessionId <= 0) {
        return '';
    }

    try {
        const text = await chatApi.suggestReply(sessionId);
        return text.trim();
    } catch (error) {
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        }
        throw error;
    }
}
