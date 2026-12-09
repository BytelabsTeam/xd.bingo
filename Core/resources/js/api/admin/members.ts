import { api } from '@/lib/api-client';
import type {
    AdminMemberActionRequest,
    AdminMemberChatMessage,
    AdminMemberDeleteRequest,
    AdminMemberDetail,
    AdminMemberEconomyInsights,
    AdminMemberEngagementInsights,
    AdminMemberInsights,
    AdminMemberMatchingInsights,
    AdminMemberOverview,
    AdminMemberReferralsInsights,
    AdminMemberTrustInsights,
    AdminMemberUserAnalytics,
    AdminMemberAnalyticsRange,
    AdminMemberReviewItem,
    AdminReport,
    PaginatedAdminMemberLikes,
    PaginatedAdminMemberProfileViews,
    PaginatedAdminMemberSessions,
    PaginatedAdminMembers,
    PaginatedAdminMemberReview,
    PaginatedAdminReports,
    PaginatedAdminWalletTransactions,
    ReportSort,
    ReportSource,
    ReportStatus,
} from '@/types/admin';
import type { Platform } from '@/types/api';

export interface AdminMemberSearchParams {
    q?: string;
    id?: number;
    platform?: Platform;
    external_user_id?: string;
    page?: number;
    per_page?: number;
}

export interface AdminReportsParams {
    status?: ReportStatus;
    source?: ReportSource;
    q?: string;
    sort?: ReportSort;
    page?: number;
    per_page?: number;
}

export const adminMembersApi = {
    search: (params: AdminMemberSearchParams = {}) =>
        api.get<PaginatedAdminMembers>('/admin/members', { ...params }),

    review: (page = 1, perPage = 20) =>
        api.get<PaginatedAdminMemberReview>('/admin/members/review', {
            page,
            per_page: perPage,
        }),

    show: (userId: number) => api.get<AdminMemberDetail>(`/admin/members/${userId}`),

    overview: (userId: number) =>
        api.get<AdminMemberOverview>(`/admin/members/${userId}/overview`),

    repairCollectableTags: (userId: number) =>
        api.post<AdminMemberOverview>(`/admin/members/${userId}/repair-collectable-tags`),

    analytics: (userId: number, range: AdminMemberAnalyticsRange = '30d') =>
        api.get<AdminMemberUserAnalytics>(`/admin/members/${userId}/analytics`, { range }),

    insights: (userId: number) => api.get<AdminMemberInsights>(`/admin/members/${userId}/insights`),

    insightsEngagement: (userId: number) =>
        api.get<AdminMemberEngagementInsights>(`/admin/members/${userId}/insights/engagement`),

    insightsEconomy: (userId: number) =>
        api.get<AdminMemberEconomyInsights>(`/admin/members/${userId}/insights/economy`),

    insightsReferrals: (userId: number) =>
        api.get<AdminMemberReferralsInsights>(`/admin/members/${userId}/insights/referrals`),

    insightsMatching: (userId: number) =>
        api.get<AdminMemberMatchingInsights>(`/admin/members/${userId}/insights/matching`),

    insightsTrust: (userId: number) =>
        api.get<AdminMemberTrustInsights>(`/admin/members/${userId}/insights/trust`),

    likes: (userId: number, side: 'sent' | 'received' | 'matched', page = 1, perPage = 20) =>
        api.get<PaginatedAdminMemberLikes>(`/admin/members/${userId}/likes`, {
            side,
            page,
            per_page: perPage,
        }),

    profileViews: (userId: number, side: 'sent' | 'received', page = 1, perPage = 20) =>
        api.get<PaginatedAdminMemberProfileViews>(`/admin/members/${userId}/profile-views`, {
            side,
            page,
            per_page: perPage,
        }),

    sessions: (userId: number, page = 1, perPage = 20) =>
        api.get<PaginatedAdminMemberSessions>(`/admin/members/${userId}/sessions`, {
            page,
            per_page: perPage,
        }),

    sessionMessages: (
        userId: number,
        sessionId: number,
        params: { per_page?: number; before_id?: number; after_id?: number } = {},
    ) =>
        api.get<{ data: AdminMemberChatMessage[] }>(
            `/admin/members/${userId}/sessions/${sessionId}/messages`,
            params,
        ),

    transactions: (userId: number, page = 1, perPage = 20) =>
        api.get<PaginatedAdminWalletTransactions>(`/admin/members/${userId}/transactions`, {
            page,
            per_page: perPage,
        }),

    memberReports: (userId: number, side: 'filed' | 'received', page = 1, perPage = 20) =>
        api.get<PaginatedAdminReports>(`/admin/members/${userId}/reports`, {
            side,
            page,
            per_page: perPage,
        }),

    suspend: (userId: number, body?: AdminMemberActionRequest) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/suspend`, body),

    ban: (userId: number, body?: AdminMemberActionRequest) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/ban`, body),

    hideFromDiscovery: (userId: number) =>
        api.post<AdminMemberReviewItem>(`/admin/members/${userId}/hide-from-discovery`),

    softDeletePhoto: (userId: number, photoId: number) =>
        api.delete<AdminMemberReviewItem>(`/admin/members/${userId}/photos/${photoId}`),

    restore: (userId: number) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/restore`),

    delete: (userId: number, body: AdminMemberDeleteRequest) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/delete`, body),

    restartOnboardingTags: (userId: number) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/restart-onboarding-tags`),

    allowOnboardingTagRestart: (userId: number) =>
        api.post<AdminMemberDetail>(`/admin/members/${userId}/allow-onboarding-tag-restart`),

    sendMessage: (userId: number, body: { body: string; media_ref?: string | null }) =>
        api.post<{ ok: boolean; delivery_status: string }>(`/admin/members/${userId}/send-message`, body),

    scanDisplayNames: () =>
        api.post<{ items: Array<{ id: number; display_name: string }>; total: number }>(
            '/admin/members/display-name-scan',
        ),

    updateDisplayName: (userId: number, displayName: string) =>
        api.patch<{ id: number; display_name: string }>(`/admin/members/${userId}/display-name`, {
            display_name: displayName,
        }),

    reports: (params: AdminReportsParams = {}) =>
        api.get<PaginatedAdminReports>('/admin/reports', {
            status: params.status,
            source: params.source,
            q: params.q,
            sort: params.sort,
            page: params.page ?? 1,
            per_page: params.per_page ?? 20,
        }),

    updateReport: async (reportId: number, body: { status: ReportStatus }) => {
        const response = await api.post<{ data: AdminReport }>(
            `/admin/reports/${reportId}/status`,
            body,
        );

        return response.data;
    },
};
