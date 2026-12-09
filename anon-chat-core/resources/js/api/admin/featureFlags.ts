import { api } from '@/lib/api-client';
import type { AdminFeatureFlags, AdminGamesFlags } from '@/types/admin';

export const adminFeatureFlagsApi = {
    getFeatures: () => api.get<AdminFeatureFlags>('/admin/features'),

    updateFeatures: (body: AdminFeatureFlags) =>
        api.put<AdminFeatureFlags>('/admin/features', body),

    getGames: () => api.get<AdminGamesFlags>('/admin/games/flags'),

    updateGames: (body: AdminGamesFlags) =>
        api.put<AdminGamesFlags>('/admin/games/flags', body),
};
