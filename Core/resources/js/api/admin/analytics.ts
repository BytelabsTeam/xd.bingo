import { api } from '@/lib/api-client';
import type {
    AdminAnalyticsOverview,
    AdminMemberAnalytics,
    AdminMemberLeaderboard,
    AdminMemberLeaderboardRange,
} from '@/types/admin';

export const adminAnalyticsApi = {
    overview: () => api.get<AdminAnalyticsOverview>('/admin/analytics/overview'),
    members: () => api.get<AdminMemberAnalytics>('/admin/analytics/members'),
    refreshMembers: () => api.post<AdminMemberAnalytics>('/admin/analytics/members/refresh'),
    leaderboard: (range: AdminMemberLeaderboardRange = 'last_7d') =>
        api.get<AdminMemberLeaderboard>('/admin/analytics/members/leaderboard', { range }),
    refreshLeaderboard: (range: AdminMemberLeaderboardRange = 'last_7d') =>
        api.post<AdminMemberLeaderboard>('/admin/analytics/members/leaderboard/refresh', { range }),
};
