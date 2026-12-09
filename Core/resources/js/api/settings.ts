import { api } from '@/lib/api-client';
import type { MemberSettings, NotificationPreferences } from '@/types/api';

export const settingsApi = {
    get: () => api.get<MemberSettings>('/settings'),

    update: (preferences: Partial<NotificationPreferences>) =>
        api.put<MemberSettings>('/settings', { preferences }),
};
