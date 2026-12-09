import { api } from '@/lib/api-client';
import type { ProductSettings, ProductSettingsUpdate } from '@/types/admin';

export const adminSettingsApi = {
    get: () => api.get<ProductSettings>('/admin/settings'),

    update: (body: ProductSettingsUpdate) => api.put<ProductSettings>('/admin/settings', body),

    testOnboardingIncompleteReminder: (telegramChatId: string) =>
        api.post<{
            ok: boolean;
            telegram_chat_id: string;
            user_id: number;
            reminder_index: number;
            max_repeats: number;
            body: string;
            button_text: string;
        }>('/admin/settings/onboarding-incomplete-reminder/test', {
            telegram_chat_id: telegramChatId,
        }),
};
