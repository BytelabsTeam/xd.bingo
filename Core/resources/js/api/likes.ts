import { api } from '@/lib/api-client';
import type {
    LikeResult,
    LikesMeta,
    LikesReceivedResponse,
    LikeUnlockResult,
} from '@/types/api';

export const likesApi = {
    meta: () => api.get<LikesMeta>('/likes/meta'),
    received: () => api.get<LikesReceivedResponse>('/likes/received'),
    send: (userId: number) => api.post<LikeResult>('/likes', { user_id: userId }),
    unlock: (likeId: number) => api.post<LikeUnlockResult>('/likes/unlock', { like_id: likeId }),
};
