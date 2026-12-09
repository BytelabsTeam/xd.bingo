import { api } from '@/lib/api-client';
import type { MemberNotification, NotificationPreferences, Paginated } from '@/types/api';

export const notificationsApi = {
    list: (page = 1, perPage = 20) =>
        api.get<Paginated<MemberNotification>>('/notifications', { page, per_page: perPage }),

    markRead: (id: number) => api.post<MemberNotification>(`/notifications/${id}/read`),

    preferences: () =>
        api.get<{ preferences: NotificationPreferences }>('/notifications/preferences'),

    updatePreferences: (preferences: Partial<NotificationPreferences>) =>
        api.put<{ preferences: NotificationPreferences }>('/notifications/preferences', {
            preferences,
        }),
};
