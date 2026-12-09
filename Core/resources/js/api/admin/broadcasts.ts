import { api } from '@/lib/api-client';
import type {
    AdminBroadcast,
    AdminBroadcastMediaUploadResult,
    AdminBroadcastSegment,
    AdminCreateBroadcastRequest,
    PaginatedAdminBroadcasts,
} from '@/types/admin';

export const adminBroadcastsApi = {
    list: (page = 1, perPage = 20) =>
        api.get<PaginatedAdminBroadcasts>('/admin/broadcasts', { page, per_page: perPage }),

    preview: (segment: AdminBroadcastSegment) =>
        api.post<{ recipient_count: number }>('/admin/broadcasts/preview', { segment }),

    create: (body: AdminCreateBroadcastRequest) =>
        api.post<AdminBroadcast>('/admin/broadcasts', body),

    uploadMedia: (file: File) => {
        const form = new FormData();
        form.append('file', file);
        return api.postForm<AdminBroadcastMediaUploadResult>('/admin/broadcasts/media', form);
    },
};
