import { api } from '@/lib/api-client';
import type {
    ApplyReferralRequest,
    ReferralCode,
    ReferralInvite,
    ReferralRewardsSummary,
} from '@/types/api';

function normalizeList<T>(response: T[] | { data: T[] }): T[] {
    return Array.isArray(response) ? response : response.data;
}

export const referralApi = {
    code: () => api.get<ReferralCode>('/referral/code'),

    apply: (data: ApplyReferralRequest) =>
        api.post<ReferralCode>('/referral/apply', data),

    invites: async () =>
        normalizeList(await api.get<ReferralInvite[] | { data: ReferralInvite[] }>('/referral/invites')),

    rewardsSummary: () => api.get<ReferralRewardsSummary>('/referral/rewards-summary'),
};
