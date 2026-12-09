import { api } from '@/lib/api-client';
import type {
    AdminFaceDetectionScanStatus,
    PaginatedAdminFaceDetectionMembers,
} from '@/types/admin';

export const adminFaceDetectionApi = {
    members: (page = 1, perPage = 20) =>
        api.get<PaginatedAdminFaceDetectionMembers>('/admin/face-detection/members', {
            page,
            per_page: perPage,
        }),

    startScan: () =>
        api.post<{ operation_id: string; resumed: boolean }>('/admin/face-detection/scan'),

    startAvatarScan: () =>
        api.post<{ operation_id: string; resumed: boolean }>('/admin/face-detection/scan-avatars'),

    activeScan: () =>
        api.get<{ active: boolean; scan: AdminFaceDetectionScanStatus | null }>(
            '/admin/face-detection/scan/active',
        ),

    scanStatus: (operationId: string) =>
        api.get<AdminFaceDetectionScanStatus>(`/admin/face-detection/scan/${operationId}`),

    purge: (photoIds: number[]) =>
        api.post<{ deleted: number }>('/admin/face-detection/purge', { photo_ids: photoIds }),

    purgeAvatars: (userIds: number[]) =>
        api.post<{ deleted: number }>('/admin/face-detection/purge-avatars', { user_ids: userIds }),

    confirmFaces: (photoIds: number[]) =>
        api.post<{ confirmed: number }>('/admin/face-detection/confirm-faces', {
            photo_ids: photoIds,
        }),

    confirmAvatarFaces: (userIds: number[]) =>
        api.post<{ confirmed: number }>('/admin/face-detection/confirm-avatar-faces', {
            user_ids: userIds,
        }),
};
