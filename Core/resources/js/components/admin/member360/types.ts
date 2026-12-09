export type Member360Tab =
    | 'overview'
    | 'analytics'
    | 'interaction'
    | 'economy'
    | 'referrals'
    | 'matching'
    | 'trust';

export const MEMBER_360_TABS: Member360Tab[] = [
    'overview',
    'analytics',
    'interaction',
    'economy',
    'referrals',
    'matching',
    'trust',
];

export type Member360AnalyticsRange = '7d' | '30d' | '90d' | 'all';

export const MEMBER_360_ANALYTICS_RANGES: Member360AnalyticsRange[] = ['7d', '30d', '90d', 'all'];
