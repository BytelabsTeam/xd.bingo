import { api } from '@/lib/api-client';
import type { AccountLoginResponse, Member } from '@/types/api';

export const accountApi = {
    login: (externalUserId: string, displayName?: string) =>
        api.post<AccountLoginResponse>('/account/login', {
            platform: 'Web',
            external_user_id: externalUserId,
            display_name: displayName ?? undefined,
        }),

    logout: () => api.post<{ message: string }>('/account/logout'),

    me: () => api.get<Member>('/account/me'),

    setActivePlatform: () =>
        api.put<Member>('/account/active-platform', { platform: 'Web' }),
};
