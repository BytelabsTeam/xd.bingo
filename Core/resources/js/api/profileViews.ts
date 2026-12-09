import { api } from '@/lib/api-client';
import type {
    ProfileViewMeta,
    ProfileViewRecordResult,
    ProfileViewReceivedResponse,
    ProfileViewUnlockResult,
} from '@/types/api';

export const profileViewsApi = {
    meta: () => api.get<ProfileViewMeta>('/profile-views/meta'),
    received: () => api.get<ProfileViewReceivedResponse>('/profile-views/received'),
    record: (userId: number) =>
        api.post<ProfileViewRecordResult>('/profile-views', { user_id: userId }),
    unlock: (profileViewId: number) =>
        api.post<ProfileViewUnlockResult>('/profile-views/unlock', {
            profile_view_id: profileViewId,
        }),
};
