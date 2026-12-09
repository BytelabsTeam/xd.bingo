import { api } from '@/lib/api-client';
import type {
    DesiredTagsPayload,
    DesiredTagsUpdateRequest,
    Profile,
    ProfileMoreInfoOptions,
    ProfilePhoto,
    ProfileUpdateRequest,
    PublicProfile,
} from '@/types/api';

export type ProfilePhotosResponse = {
    photos: ProfilePhoto[];
    max_photos: number;
    primary_face_ready: boolean;
};

export type ProfilePrimaryPhotoResponse = ProfilePhotosResponse & {
    photo: ProfilePhoto;
};

export const profileApi = {
    get: () => api.get<Profile>('/profile'),

    update: (data: ProfileUpdateRequest) => api.put<Profile>('/profile', data),

    getMoreInfoOptions: () => api.get<ProfileMoreInfoOptions>('/profile/more-info/options'),

    getDesiredTags: () => api.get<DesiredTagsPayload>('/profile/desired-tags'),

    updateDesiredTags: (data: DesiredTagsUpdateRequest) =>
        api.put<DesiredTagsPayload>('/profile/desired-tags', data),

    getPublic: (userId: number) => api.get<PublicProfile>(`/profile/${userId}`),

    uploadAvatar: (file: File) => {
        const formData = new FormData();
        formData.append('avatar', file);
        return api.postForm<Profile>('/profile/avatar', formData);
    },

    listPhotos: () => api.get<ProfilePhotosResponse>('/profile/photos'),

    uploadSecondaryPhotos: (files: File[]) => {
        const formData = new FormData();
        files.forEach((file) => formData.append('photos[]', file));
        return api.postForm<ProfilePhotosResponse>('/profile/photos', formData);
    },

    uploadOrReplacePrimary: (file: File) => {
        const formData = new FormData();
        formData.append('photo', file);
        return api.postForm<ProfilePrimaryPhotoResponse>('/profile/photos/primary', formData);
    },

    deletePhoto: (photoId: number) => api.delete<ProfilePhotosResponse>(`/profile/photos/${photoId}`),

    setPrimary: (photoId: number) =>
        api.post<ProfilePhotosResponse>(`/profile/photos/${photoId}/primary`),

    completeOnboarding: () => api.post<Profile>('/profile/complete-onboarding'),
};
