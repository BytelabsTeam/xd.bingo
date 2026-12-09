import type {
    ChatProductLine,
    ChatSession,
    ChatSessionStatus,
    Gender,
    Paginated,
    Platform,
    VerificationStatus,
} from '@/types/api';

export type AccountStatus = 'Active' | 'Suspended' | 'Banned' | 'Deleted';
export type ReferralStatus = 'Invited' | 'Qualified' | 'Rewarded';
export type ReferralAwardTrigger = 'signup' | 'onboarding_started' | 'onboarding_completed';
export type ReportStatus = 'Open' | 'Reviewed' | 'Dismissed';
export type ReportSource = 'Discovery' | 'Chat' | 'AnonymousLink';
export type ReportSort = 'newest' | 'oldest';
export type BroadcastStatus = 'Pending' | 'Sending' | 'Sent' | 'Failed';

export interface CoinRate {
    id: number;
    irr_per_coin: number;
    effective_at: string;
    is_current: boolean;
}

export type CoinPlanDiscountType = 'none' | 'percentage' | 'fixed';

export interface CoinPlan {
    id: number;
    title: string;
    coins: number;
    discount_type: CoinPlanDiscountType;
    discount_value: number;
    discount_percent: number | null;
    irr_per_coin: number | null;
    base_price_irr: number | null;
    discount_amount_irr: number | null;
    price_irr: number | null;
    is_purchasable: boolean;
    is_active: boolean;
    sort_order: number;
}

export interface AdminCoinPlanRequest {
    title: string;
    coins: number;
    discount_type: CoinPlanDiscountType;
    discount_value: number;
    is_active?: boolean;
    sort_order?: number;
}

export interface AdminMemberSummary {
    id: number;
    display_name: string | null;
    telegram_username?: string | null;
    verification_status: VerificationStatus;
    account_status: AccountStatus;
    active_platform: Platform | null;
    last_active_at: string | null;
    onboarding_completed?: boolean;
    onboarding_tag_restart_used_at?: string | null;
    onboarding_tag_restart_available?: boolean;
    current_plan?: { code: string; name: string; is_free_tier: boolean };
    platforms?: { platform: Platform; external_user_id: string; telegram_username?: string | null }[];
}

export interface AdminMemberReviewPhoto {
    id: number;
    url: string;
    is_primary: boolean;
    sort_order: number;
}

export interface AdminFaceDetectionPhoto {
    id: number;
    url: string;
    sort_order: number;
    is_primary: boolean;
    face_detected: boolean | null;
}

export interface AdminFaceDetectionMember {
    id: number;
    display_name: string | null;
    has_face_in_profile: boolean;
    photos: AdminFaceDetectionPhoto[];
}

export interface AdminFaceDetectionInvalidPhoto {
    id: number;
    user_id: number;
    display_name: string | null;
    url: string;
    is_primary: boolean;
    source?: 'gallery' | 'avatar';
}

export type AdminFaceDetectionScanKind = 'gallery' | 'avatar';

export type AdminFaceDetectionScanStatusValue =
    | 'queued'
    | 'running'
    | 'completed'
    | 'failed'
    | 'not_found'
    | 'unknown';

export interface AdminFaceDetectionScanStatus {
    operation_id: string;
    status: AdminFaceDetectionScanStatusValue;
    scan_kind?: AdminFaceDetectionScanKind;
    total: number;
    processed: number;
    with_face: number;
    without_face: number;
    errors: number;
    invalid_photos: AdminFaceDetectionInvalidPhoto[];
    error_message: string | null;
}

export interface AdminMemberReviewItem {
    id: number;
    display_name: string | null;
    gender: Gender | null;
    city: { id: number; name: string } | null;
    bio: string | null;
    profile_hidden: boolean;
    account_status: AccountStatus;
    photos: AdminMemberReviewPhoto[];
}

export interface AdminMemberPlatform {
    platform: Platform;
    external_user_id: string;
    platform_display_name?: string | null;
    telegram_username?: string | null;
    linked_at: string | null;
    last_seen_at: string | null;
}

export type FunnelStepState = 'completed' | 'pending' | 'abandoned' | 'rejected';
export type AiOnboardingSessionStatus = 'InProgress' | 'Completed' | 'Abandoned';
export type TagType =
    | 'Appearance'
    | 'Personality'
    | 'Habits'
    | 'Lifestyle'
    | 'Interests'
    | 'Values'
    | 'Behavior';
export type TagSource = 'AiOnboarding' | 'PhotoAnalysis' | 'BehaviorSynthesis';

export interface AdminTagCoverage {
    self: Record<TagType, number>;
    desired: Record<TagType, number>;
    behavior: number;
    is_complete: boolean;
    gaps: string[];
}

export interface AdminUserProfilePhoto {
    id: number;
    url: string;
    sort_order: number;
    is_primary: boolean;
    face_detected: boolean | null;
    analysis_pending: boolean;
    ai_analysis: {
        summary: string | null;
        appearance_tags: string[];
    } | null;
}

export interface AdminMemberTag {
    id: number;
    name: string;
    type: TagType;
    assignment_type: 'Self' | 'Desired';
    source: TagSource | null;
}

export interface AdminOnboardingMessage {
    role: 'user' | 'assistant' | string;
    content: string;
    content_type?: string;
    photo_url?: string;
}

export interface AdminMemberOnboarding {
    onboarding_completed: boolean;
    onboarding_tag_restart_used_at: string | null;
    onboarding_tag_restart_available: boolean;
    latest_session: {
        id: number;
        status: AiOnboardingSessionStatus;
        kind?: string | null;
        created_at: string | null;
        updated_at: string | null;
        missing_requirements: string[];
        conversation_phase: string | null;
        nearby_match_estimate: number | null;
        pending_location: Record<string, string> | null;
        messages: AdminOnboardingMessage[];
    } | null;
    sessions_summary: {
        total: number;
        abandoned_count: number;
        started_at: string | null;
    };
}



export type AdminBatchOp = 'onboarding_retag' | 'profile_text_backfill';

export interface AdminMemberProfile {
    id: number;
    display_name: string | null;
    phone: string | null;
    email: string | null;
    gender: Gender | null;
    birth_date: string | null;
    height: number | null;
    province: { id: number; name: string } | null;
    city: { id: number; name: string } | null;
    bio: string | null;
    avatar_path: string | null;
    avatar_url: string | null;
    photos?: AdminUserProfilePhoto[];
    tags?: {
        self: AdminMemberTag[];
        desired: AdminMemberTag[];
        behavior?: AdminMemberTag[];
    };
    own_tags?: Array<{
        id: number;
        name: string;
        category: string;
        tag_id: number;
        is_active: boolean;
        sort_order: number;
    }>;
    tag_coverage?: AdminTagCoverage;
    verification_status: VerificationStatus;
    verification_rejected_at: string | null;
    active_platform: Platform | null;
    active_platform_at: string | null;
    referral_code: string;
    referral_status: ReferralStatus | null;
    referral_qualified_at: string | null;
    referral_rewarded_at: string | null;
    referred_by: { id: number; display_name: string | null; referral_code: string } | null;
    anonymous_link_slug: string | null;
    profile_hidden: boolean;
    has_face_in_profile: boolean;
    onboarding_completed: boolean;
    has_geo: boolean;
    geo?: {
        is_active: boolean;
        updated_at: string | null;
        source: string | null;
        stale: boolean;
    } | null;
    last_active_at: string | null;
    created_at: string | null;
}

export interface AdminMemberDetail {
    member: AdminMemberProfile;
    account_status: AccountStatus;
    deleted_at?: string | null;
    deletion_reason?: string | null;
    deleted_by?: { id: number; display_name: string | null } | null;
    platforms: AdminMemberPlatform[];
    active_session: ChatSession | null;
    onboarding?: AdminMemberOnboarding;
}

export interface AdminMemberPlanSnapshot {
    plan: {
        id: number;
        code: string;
        name: string;
        is_free_tier?: boolean;
        sort_order?: number;
    };
    starts_at: string | null;
    ends_at: string | null;
    source: string | null;
    status: string | null;
    duration?: string | null;
}

export interface AdminMemberOverview {
    member: AdminMemberProfile;
    onboarding: AdminMemberOnboarding;
    funnel: Record<string, string | null>;
    funnel_states: Record<string, FunnelStepState | null>;
    engagement: {
        total_sessions: number;
        active_sessions: number;
        messages_sent: number;
        messages_received: number;
    };
    subscription?: AdminMemberPlanSnapshot;
}

export interface AdminMemberLikeRow {
    id: number;
    direction: 'sent' | 'received';
    counterparty: { id: number; display_name: string | null } | null;
    unlocked: boolean;
    unlock_kind: 'paid' | 'free_match' | null;
    matched: boolean;
    chat_session_id: number | null;
    created_at: string | null;
    unlocked_at: string | null;
    matched_at: string | null;
}

export interface AdminMemberLikesSummary {
    sent: number;
    received: number;
    received_locked: number;
    received_unlocked: number;
    received_unlocked_paid: number;
    matched: number;
}

export interface AdminMemberProfileViewRow {
    id: number;
    direction: 'sent' | 'received';
    counterparty: { id: number; display_name: string | null } | null;
    unlocked: boolean;
    unlock_kind: 'paid' | 'free' | null;
    chat_session_id: number | null;
    created_at: string | null;
    last_viewed_at: string | null;
    unlocked_at: string | null;
}

export interface AdminMemberProfileViewsSummary {
    sent: number;
    received: number;
    received_locked: number;
    received_unlocked: number;
    received_unlocked_paid: number;
}

export interface AdminMemberChatMessage {
    id: number;
    session_id: number;
    content_type: string;
    body: string | null;
    media_ref: string | null;
    media_kind: string | null;
    media_view_mode?: string | null;
    media_view_duration_seconds?: number | null;
    media_state?: string | null;
    media_url: string | null;
    thumbnail_url: string | null;
    side: 'self' | 'partner' | 'system';
    sender: {
        id: number;
        display_name: string | null;
        avatar_url: string | null;
    } | null;
    reply_to_message_id: number | null;
    deleted_at: string | null;
    created_at: string | null;
}

export interface AdminMemberInsights {
    engagement: {
        days_since_signup: number | null;
        days_since_last_active: number | null;
        is_active_7d: boolean;
        is_active_30d: boolean;
        total_sessions: number;
        active_sessions: number;
        sessions_by_product_line: Record<ChatProductLine, number>;
        messages_sent: number;
        messages_received: number;
        pinned_sessions: number;
    };
    funnel: Record<string, string | null>;
    funnel_states: Record<string, FunnelStepState | null>;
    economy: {
        current_plan?: { id: number; code: string; name: string; is_free_tier?: boolean };
        subscription?: AdminMemberPlanSnapshot;
        scheduled?: {
            plan: { id: number; code: string; name: string };
            starts_at: string | null;
            ends_at: string | null;
            source: string;
        } | null;
        remaining_quotas?: Record<string, number | null>;
        entitlements?: Record<string, unknown>;
        lifetime_purchased_irr?: number;
        payments?: Array<{
            id: number;
            status: string | null;
            amount_irr: number;
            plan_price_id?: number | null;
            paid_at: string | null;
            created_at: string | null;
        }>;
        subscriptions?: Array<{
            id: number;
            plan_code: string | null;
            status: string | null;
            source: string | null;
            starts_at: string | null;
            ends_at: string | null;
            duration: string | null;
        }>;
    };
    matching: {
        queue_joins: number;
        current_queue_status: string | null;
        total_matches: number;
        reveal_count: number;
    };
    discovery: {
        boost_days_remaining?: number;
        boost_active?: boolean;
    };
    referrals: {
        invites_count: number;
        qualified_count: number;
        rewarded_count: number;
        milestone_qualified_count?: number;
        milestones?: {
            milestone_key: string;
            threshold: number;
            plan_code: string;
            duration: string;
            claimed: boolean;
            granted: boolean;
            claimed_at: string | null;
        }[];
        next_milestone?: {
            milestone_key: string;
            plan_code: string;
            threshold: number;
            remaining: number;
        } | null;
        referees: {
            id: number;
            display_name: string | null;
            referral_status: ReferralStatus | null;
            referral_qualified_at: string | null;
            created_at: string | null;
        }[];
    };
    trust: {
        reports_filed_count: number;
        reports_received_count: number;
        blocks_given_count: number;
        blocks_received_count: number;
        open_reports_count: number;
    };
}

export interface AdminMemberEngagementInsights {
    engagement: AdminMemberInsights['engagement'];
}

export interface AdminMemberEconomyInsights {
    economy: AdminMemberInsights['economy'];
}

export interface AdminMemberReferralsInsights {
    referrals: AdminMemberInsights['referrals'];
}

export interface AdminMemberMatchingInsights {
    matching: AdminMemberInsights['matching'];
    discovery: AdminMemberInsights['discovery'];
}

export interface AdminMemberTrustInsights {
    trust: AdminMemberInsights['trust'];
}

export type AdminMemberAnalyticsRange = '7d' | '30d' | '90d' | 'all';

export type AdminMemberPersona =
    | 'Onboarding'
    | 'Lurker'
    | 'Matcher'
    | 'Chatter'
    | 'Gamer'
    | 'Payer'
    | 'AtRisk';

export type AdminMemberFeatureStatus = 'never' | 'tried' | 'adopted' | 'power';

export interface AdminMemberFeatureUsage {
    key: string;
    status: AdminMemberFeatureStatus;
    window_count: number;
    lifetime_count: number;
    window_coins: number;
    lifetime_coins: number;
    first_used_at: string | null;
    last_used_at: string | null;
    success: Record<string, number | string | null>;
    paid_only_signal: boolean;
    intensity: number;
}

export interface AdminMemberUserAnalytics {
    range: AdminMemberAnalyticsRange;
    timezone: string;
    persona: AdminMemberPersona;
    health: {
        days_since_signup: number | null;
        days_since_last_active: number | null;
        last_active_at: string | null;
        is_active_7d: boolean;
        is_active_30d: boolean;
        active_days: number;
        window_days: number;
        stickiness: number;
        activation: {
            onboarding_completed: boolean;
            first_match: boolean;
            first_message: boolean;
            first_spend: boolean;
        };
        feature_breadth: number;
        feature_breadth_total: number;
        primary_feature: string | null;
        is_payer: boolean;
        lifetime_purchased: number;
        lifetime_spent: number;
        wallet_balance?: number;
        risk: {
            open_reports: number;
            blocks_received: number;
        };
    };
    features: AdminMemberFeatureUsage[];
    activity: {
        daily_trend: Array<{
            date: string;
            presence_hours: number;
            messages_sent: number;
            coins_spent: number;
        }>;
        hourly_presence: Array<{ hour: number; count: number }>;
        hourly_volume: Array<{
            hour: number;
            messages: number;
            likes: number;
            matches: number;
            chat_starts: number;
        }>;
        dow_hour_heatmap: Array<{ dow: number; hour: number; engagers: number }>;
    };
    social_funnel: {
        steps: Array<{
            key: string;
            count: number;
            percent_of_total: number;
            percent_of_previous: number;
        }>;
        like_to_match_rate: number | null;
        match_to_message_rate: number | null;
    };
    time_to_value: {
        hours_to_onboarding_complete: number | null;
        hours_to_first_session: number | null;
        hours_to_first_match: number | null;
        hours_to_first_message: number | null;
        hours_to_first_inbound_reply: number | null;
        hours_to_first_spend: number | null;
    };
    chat_behavior: {
        messages_sent: number;
        messages_received: number;
        threads: number;
        avg_messages_per_thread: number | null;
        reply_attractiveness: number | null;
        active_sessions: number;
        pinned_sessions: number;
        sessions_by_product_line: Record<string, number>;
    };
    economy_behavior: {
        is_payer: boolean;
        lifetime_purchased: number;
        lifetime_granted: number;
        lifetime_spent: number;
        window_spent: number;
        grant_share_of_inflow: number | null;
        first_spend_at: string | null;
        last_spend_at: string | null;
        top_spend_reasons: Array<{ key: string; total_coins: number; count: number }>;
        top_feature_by_coins: string | null;
        balance: number;
    };
    trust: {
        reports_filed: number;
        reports_received: number;
        open_reports: number;
        blocks_given: number;
        blocks_received: number;
    };
    chat_requests: {
        outgoing: { total: number; by_status: Record<string, number> };
        incoming: { total: number; by_status: Record<string, number> };
    };
    engagement_tier: {
        window: string;
        tier: string;
        score: number;
        messages: number;
        likes: number;
    };
}

export interface AdminMemberSessionRow {
    session_id: number;
    product_line: ChatProductLine;
    status: ChatSessionStatus | null;
    is_active: boolean;
    last_message_at: string | null;
    unread_count: number;
    pinned_at: string | null;
    muted_at: string | null;
    started_at: string | null;
    ended_at: string | null;
    partner: { id: number; display_name: string | null } | null;
}

export interface AdminWalletTransaction {
    id: number;
    type: string;
    spend_reason: string | null;
    amount: number;
    balance_after: number;
    reference_type: string | null;
    reference_id: number | null;
    meta: Record<string, unknown> | null;
    created_at: string;
}

export interface AdminReport {
    id: number;
    source: string;
    reason: string | null;
    status: ReportStatus;
    reporter: { id: number; display_name: string | null } | null;
    reported_user: { id: number; display_name: string | null } | null;
    created_at: string;
    updated_at?: string;
}

export interface AdminAnalyticsOverview {
    members: {
        total: number;
        verified_count: number;
        verified_percent: number;
        onboarding_completed: number;
        onboarding_incomplete: number;
        by_platform: Record<Platform, number>;
    };
    engagement: {
        active_sessions: number;
        messages_today: number;
    };
    economy: {
        last_30_days: {
            payments: { total_irr: number; count: number };
            active_subscriptions: number;
        };
    };
}

export interface AnalyticsCountPercent {
    count: number;
    percent: number;
}

export interface AnalyticsKeyedCount {
    key: string;
    count: number;
    percent?: number;
    total_coins?: number;
    id?: number;
}

export interface AnalyticsFunnelStep {
    key: string;
    count: number;
    percent_of_total: number;
    percent_of_previous: number;
}

export interface AnalyticsChatRequestWindow {
    sent: number;
    by_status: AnalyticsKeyedCount[];
    acceptance_rate: number;
    unique_senders: number;
    unique_recipients: number;
}

export interface AnalyticsDirectChatWindow {
    new_threads: number;
    messages_sent: number;
    unique_senders: number;
    active_threads_7d: number;
}

export interface AdminMemberAnalytics {
    meta: {
        generated_at: string;
        cached_at: string;
        expires_at: string;
        ttl_seconds: number;
    };
    summary: {
        total_active_members: number;
        gender_balance_score: number;
        gender_is_balanced: boolean;
        onboarding_completion_rate: number;
        dau: number;
        wau: number;
        mau: number;
        stickiness: number;
        verified_percent: number;
        match_rate: number;
        payer_conversion: number;
        retention_7d: number;
    };
    demographics: {
        gender: AnalyticsKeyedCount[];
        gender_balance_score: number;
        gender_is_balanced: boolean;
        age_buckets: AnalyticsKeyedCount[];
        avg_age: number | null;
        median_age: number | null;
        gender_by_age_bucket: Array<{
            key: string;
            Male: number;
            Female: number;
            Other: number;
            Unknown: number;
        }>;
        top_provinces: AnalyticsKeyedCount[];
        top_cities: AnalyticsKeyedCount[];
    };
    onboarding_funnel: {
        steps: AnalyticsFunnelStep[];
        conversion_rates: {
            start_to_complete: number;
            signup_to_complete: number;
        };
    };
    profile_completeness: {
        score_buckets: AnalyticsKeyedCount[];
        avg_score: number;
        median_score: number;
        has_primary_photo: AnalyticsCountPercent;
        has_bio: AnalyticsCountPercent;
        profile_hidden: AnalyticsCountPercent;
        tag_coverage_matrix: {
            self: Record<string, number>;
            desired: Record<string, number>;
        };
    };
    engagement: {
        active_7d: AnalyticsCountPercent;
        active_30d: AnalyticsCountPercent;
        inactive_30d_plus: AnalyticsCountPercent;
        last_seen_buckets: AnalyticsKeyedCount[];
        signup_trend: Array<{ date: string; count: number }>;
        avg_sessions_per_user: number;
        avg_messages_sent: number;
    };
    hourly_activity: {
        timezone: string;
        label: string;
        windows: Record<
            'today' | 'last_7d' | 'last_30d',
            {
                by_hour: Array<{
                    hour: number;
                    engagers: number;
                    Male: number;
                    Female: number;
                    Other: number;
                    Unknown: number;
                    presence_au: number;
                    messages: number;
                    likes: number;
                    matches: number;
                    chat_starts: number;
                    gender_gap: number;
                }>;
                dow_hour_heatmap: Array<{ dow: number; hour: number; engagers: number }>;
                peak_hour: number;
                peak_engagers: number;
            }
        >;
    };
    retention: {
        weeks: number[];
        cohorts: Array<{
            week_start: string;
            cohort_size: number;
            retention: Record<string, number | null>;
        }>;
        classic: {
            d1_percent: number;
            d3_percent: number;
            d7_percent: number;
            d1_count: number;
            d3_count: number;
            d7_count: number;
            eligible_d1: number;
            eligible_d3: number;
            eligible_d7: number;
        };
        reactivation_rate_7d: number;
        reactivated_count: number;
        churn_risk_count: number;
    };
    social_interactions: {
        summary: {
            active_chats_today: number;
            messages_today: number;
            chat_requests_today: number;
            direct_messages_today: number;
        };
        chat_requests: {
            today: AnalyticsChatRequestWindow;
            last_7d: AnalyticsChatRequestWindow;
            all_time: AnalyticsChatRequestWindow;
        };
        direct_chats: {
            today: AnalyticsDirectChatWindow;
            last_7d: AnalyticsDirectChatWindow;
            all_time: AnalyticsDirectChatWindow;
        };
        post_onboarding: {
            completed_count: number;
            sent_chat_request_count: number;
            sent_chat_request_percent: number;
            opened_direct_chat_count: number;
            opened_direct_chat_percent: number;
            sent_message_count: number;
            sent_message_percent: number;
        };
    };
    social_funnel: {
        window: string;
        likes: number;
        unique_likers: number;
        like_rate: number;
        matched_likes: number;
        like_to_match_percent: number;
        match_sessions: number;
        matches_with_message: number;
        match_to_first_message_percent: number;
        median_messages_per_thread: number | null;
        reply_latency_p50_seconds: number | null;
        reply_latency_sample_size: number;
    };
    time_to_value: {
        cohort_window_days: number;
        cohort_size: number;
        ttfm_median_hours: number | null;
        ttfm_sample_size: number;
        ttf_match_median_hours: number | null;
        ttf_match_sample_size: number;
        day0_activation_percent: number;
        day0_activated_count: number;
    };
    market_health: {
        window: string;
        gender_engagement_gap_by_hour: Array<{
            hour: number;
            Male: number;
            Female: number;
            gap: number;
        }>;
        request_acceptance_by_sender_gender: Array<{
            key: string;
            acceptance_rate: number;
            decided: number;
        }>;
        request_acceptance_by_recipient_gender: Array<{
            key: string;
            acceptance_rate: number;
            decided: number;
        }>;
        outbound_pressure: {
            Male: { requests: number; active: number; per_active: number };
            Female: { requests: number; active: number; per_active: number };
        };
        fresh_supply_percent: number;
        fresh_supply_count: number;
        discoverable_count: number;
    };
    engagement_tiers: {
        window: string;
        tiers: AnalyticsKeyedCount[];
        messages_from_top_10_percent: number;
        top_10_message_count: number;
        total_messages: number;
    };
    monetization: {
        payers_count: number;
        payer_conversion_percent: number;
        users_with_quota_usage?: number;
        quota_by_feature?: AnalyticsKeyedCount[];
        spend_by_reason?: AnalyticsKeyedCount[];
        bonus_grants: AnalyticsKeyedCount[];
    };
    referral: {
        organic: AnalyticsCountPercent;
        referred: AnalyticsCountPercent;
        funnel: AnalyticsKeyedCount[];
        avg_invites_per_referrer: number;
    };
    trust_moderation: {
        suspended: number;
        banned: number;
        deleted: number;
        verification_rejected: number;
        account_status_breakdown: AnalyticsKeyedCount[];
        reports_by_reason: AnalyticsKeyedCount[];
        reports_by_status: AnalyticsKeyedCount[];
        blocks_given_total: number;
        blocks_received_total: number;
        deletion_reasons: AnalyticsKeyedCount[];
    };
}

export type AdminMemberLeaderboardRange = 'today' | 'last_7d' | 'last_30d' | 'all';

export type AdminMemberLeaderboardSignal =
    | 'messages_sent'
    | 'messages_received'
    | 'likes_given'
    | 'likes_received'
    | 'matches';

export interface AdminMemberLeaderboardMetrics {
    messages_sent: number;
    messages_received: number;
    likes_given: number;
    likes_received: number;
    matches: number;
}

export interface AdminMemberLeaderboardEntry {
    rank: number;
    score: number;
    primary_signal: AdminMemberLeaderboardSignal;
    member: {
        id: number;
        display_name: string | null;
        avatar_url: string | null;
        is_verified: boolean;
    };
    metrics: AdminMemberLeaderboardMetrics;
    score_breakdown: AdminMemberLeaderboardMetrics;
}

export interface AdminMemberLeaderboard {
    meta: {
        range: AdminMemberLeaderboardRange;
        timezone: string;
        generated_at: string;
        cached_at: string;
        expires_at: string;
        ttl_seconds: number;
    };
    weights: AdminMemberLeaderboardMetrics;
    entries: AdminMemberLeaderboardEntry[];
}

export interface RandomMatchFilterPrice {
    filter_type_id: number;
    code: string;
    label: string;
    is_billable: boolean;
    coin_cost: number;
    price_id?: number;
}

export interface AdminFeaturePrices {
    reveal_random_match_profile_coins: number;
    discovery_boost_coins: number;
    verification_reward_coins: number;
    profile_completion_reward_coins: number;
    chat_request_to_member_coins: number;
    chat_request_to_verified_member_coins: number;
    chat_request_accept_to_member_coins: number;
    chat_request_accept_to_verified_member_coins: number;
    chat_request_accept_gender_exempt: Gender[];
    random_match_queue_join_coins: number;
    direct_message_to_member_coins: number;
    direct_message_to_verified_member_coins: number;
    direct_message_to_member_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    direct_message_to_verified_member_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    ai_match_unlock_profile_coins: number;
    tag_pair_match_run_coins: number;
    like_send_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    like_unlock_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    profile_view_unlock_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    truth_or_dare_start_coins: number;
    truth_or_dare_queue_join_coins: number;
    chat_ai_suggest_message_coins: number;
    truth_or_dare_ai_ask_coins: number;
    quiz_battle_start_coins: number;
    quiz_battle_queue_join_coins_by_gender: Record<'Male' | 'Female' | 'Other', number>;
    quiz_battle_category_reroll_coins: number;
    quiz_battle_reveal_answer_coins: number;
    quiz_battle_remove_two_coins: number;
    quiz_battle_winner_reward_coins: number;
    member_search_base_coins: number;
    random_match_filters: RandomMatchFilterPrice[];
    member_search_filters: RandomMatchFilterPrice[];
}

export type AdminRevenueGranularity = 'day' | 'week' | 'month' | 'year' | 'auto';

export interface AdminRevenueKpis {
    revenue_irr: number;
    orders: number;
    paying_users: number;
    arppu_irr: number;
    aov_irr: number;
    discount_irr: number;
    list_revenue_irr: number;
    first_time_payers: number;
    returning_payers: number;
    first_time_orders: number;
    returning_orders: number;
    first_time_share_pct: number;
    delta: {
        revenue_irr_pct: number | null;
        orders_pct: number | null;
        paying_users_pct: number | null;
        arppu_irr_pct: number | null;
        aov_irr_pct: number | null;
        discount_irr_pct: number | null;
    };
}

export interface AdminRevenuePlanRow {
    plan_code: string;
    orders: number;
    revenue_irr: number;
    discount_irr: number;
    unique_buyers: number;
    aov_irr: number;
    share_pct: number;
}

export interface AdminRevenueDurationRow {
    duration: string;
    orders: number;
    revenue_irr: number;
    discount_irr: number;
    unique_buyers: number;
    aov_irr: number;
    share_pct: number;
    effective_monthly_irr: number;
}

export interface AdminRevenueSkuRow {
    plan_code: string;
    duration: string;
    orders: number;
    revenue_irr: number;
    discount_irr: number;
    unique_buyers: number;
    aov_irr: number;
    share_pct: number;
}

export interface AdminRevenueReport {
    from: string;
    to: string;
    granularity: Exclude<AdminRevenueGranularity, 'auto'>;
    timezone: string;
    filters: {
        plan_code: string | null;
        duration: string | null;
    };
    definitions: {
        cash_basis?: string;
        currency?: string;
        excludes?: string;
        estimated_mrr?: string;
    };
    kpis: AdminRevenueKpis;
    previous_period: {
        from: string;
        to: string;
        revenue_irr: number;
        orders: number;
        paying_users: number;
    };
    series: {
        revenue: Array<{ bucket: string; revenue_irr: number; orders: number }>;
        by_plan: Array<Record<string, string | number>>;
        by_duration: Array<Record<string, string | number>>;
    };
    by_plan: AdminRevenuePlanRow[];
    by_duration_rows: AdminRevenueDurationRow[];
    sku_matrix: AdminRevenueSkuRow[];
    timing: {
        by_hour: Array<{ hour: number; orders: number; revenue_irr: number }>;
        by_dow: Array<{ dow: number; orders: number; revenue_irr: number }>;
        dow_hour: Array<{ dow: number; hour: number; orders: number }>;
    };
    subscription_health: {
        active_paid: number;
        active_grant: number;
        active_total: number;
        estimated_mrr_irr: number;
        by_source: Record<string, number>;
        by_plan_paid: Record<string, number>;
    };
    /** @deprecated Prefer kpis — kept for integration compatibility */
    by_duration?: Record<string, { count: number; total_irr: number }>;
    payments: {
        count: number;
        total_irr: number;
    };
}

export interface ProductSettings {
    onboarding: {
        init_wallet_balance_coins?: number;
        ai_onboarding_fixed_questions?: string[];
        ai_onboarding_min_tags_per_type?: Record<string, number>;
        ai_onboarding_max_photos?: number;
        ai_onboarding_photo_skippable?: boolean;
        ai_onboarding_photo_analysis_enabled?: boolean;
        location_geocoding_enabled?: boolean;
        location_geocoding_debug?: boolean;
        own_tags_max_per_user?: number;
        onboarding_incomplete_reminder_enabled?: boolean;
        onboarding_incomplete_reminder_delay_hours?: number;
        onboarding_incomplete_reminder_interval_hours?: number;
        onboarding_incomplete_reminder_max_repeats?: number;
        onboarding_incomplete_reminder_message?: string | null;
        onboarding_incomplete_reminder_button_text?: string | null;
    };
    referral: {
        referral_award_trigger?: ReferralAwardTrigger | null;
        referral_share_url_templates?: Record<string, string> | null;
        referral_milestone_program_started_at?: string | null;
    };
    discovery: {
        discovery_refresh_interval_minutes: number;
        discovery_active_user_window_minutes: number;
        discovery_max_list_size: number;
        discovery_page_size: number;
        discovery_boost_coins: number;
        discovery_boost_duration_hours: number;
    };
    matching: {
        match_cooldown_days: number;
        match_queue_weights: Record<string, unknown>;
        match_queue_eligibility: Record<string, unknown>;
        random_match_tag_overlap_percent: number;
        ai_match_unlock_profile_coins: number;
        ai_match_list_size: number;
        ai_match_cooldown_days: number;
        ai_match_daily_reminder_enabled: boolean;
        ai_match_daily_reminder_time: string;
        ai_match_reminder_interval_days: number;
        tag_pair_match_free_uses: number;
        tag_pair_match_run_coins: number;
        tag_pair_match_reel_size: number;
    };
    economy: {
        verification_reward_plan_days?: number;
        signup_bonus_plan_days?: number;
        quiz_battle_winner_reward_plan_days?: number;
        reward_plan_code?: string;
    };
    member_search: {
        member_search_base_coins: number;
        member_search_max_results: number;
        member_search_result_ttl_minutes: number;
        member_search_refund_on_empty: boolean;
        member_search_active_within_days: number;
    };
    ai: {
        openai_base_url: string;
        openai_api_token: string | null;
        openai_api_token_configured?: boolean;
        openai_model: string;
        openai_vision_model: string;
        ai_system_prompt_chat_suggest?: string | null;
        ai_system_prompt_tod_question?: string | null;
        ai_system_prompt_tag_pair_match_compatibility?: string | null;
    };
    games: {
        truth_or_dare_max_consecutive_picks: number;
        truth_or_dare_asked_questions_ttl_days: number;
        chat_ai_context_message_count: number;
    };
    integration: {
        realtime_bridge_token_ttl_hours: number;
    };
    chat: {
        chat_media_signed_url_expiry_enabled: boolean;
        chat_media_signed_url_ttl_hours: number;
        direct_request_max_pending_outgoing: number;
        direct_request_ttl_hours: number;
        like_match_system_message_fa?: string;
        like_match_system_message_en?: string;
        unmatch_system_message_fa?: string;
        unmatch_system_message_en?: string;
    };
}

/** Any subset of settings — the backend validates each key with `sometimes`, so partial group updates are valid. */
type DeepPartial<T> = {
    [K in keyof T]?: T[K] extends object ? DeepPartial<T[K]> : T[K];
};

export type ProductSettingsUpdate = DeepPartial<ProductSettings>;

export type AiOnboardingStepKind =
    | 'base_data_display_name'
    | 'base_data_gender'
    | 'base_data_birth_date'
    | 'location'
    | 'looking_for'
    | 'own_tag_appearance'
    | 'tag_collection'
    | 'match_preview'
    | 'photo'
    | 'behavior_synthesis'
    | 'confirm'
    | 'hardcoded_message';

export type TagAssignmentType = 'Self' | 'Desired';

export interface AiOnboardingHardcodedMessage {
    content_fa?: string;
    content_en?: string;
}

export interface AiOnboardingChoiceOption {
    id: string;
    fa: string;
    en: string;
}

export interface AiOnboardingExtractionConfig {
    auto_advance?: boolean;
    min_required?: number;
    quick_replies?: string[];
    candidate_count?: number;
    /** @deprecated Unused at runtime; kept for older payloads. */
    enabled?: boolean;
    /** @deprecated Unused at runtime; kept for older payloads. */
    target_tag_type?: TagType;
    /** @deprecated Unused at runtime; kept for older payloads. */
    assignment_type?: TagAssignmentType;
    /** @deprecated Unused; choice chips removed. */
    choice_options?: AiOnboardingChoiceOption[];
}

export interface AiOnboardingStep {
    id: number;
    key: string;
    title: Record<'fa' | 'en', string> | null;
    kind: AiOnboardingStepKind;
    tag_type: TagType | null;
    tag_types: TagType[];
    assignment_type: TagAssignmentType | null;
    enabled: boolean;
    sort_order: number;
    prompts: Record<string, Record<'fa' | 'en', string>> | null;
    hardcoded_messages: AiOnboardingHardcodedMessage[] | null;
    extraction_config: AiOnboardingExtractionConfig | null;
    created_at: string;
    updated_at: string;
}

export type AiOnboardingSystemPromptType =
    | 'location'
    | 'extract_self_soft'
    | 'extract_desired_appearance'
    | 'extract_desired_soft'
    | 'profile_text_self_analysis'
    | 'profile_text_desired_analysis';

export interface AiOnboardingPlaceholderMeta {
    key: string;
    example: unknown;
}

export interface AiOnboardingPlaceholderGuide {
    system_prompts: Partial<Record<AiOnboardingSystemPromptType, AiOnboardingPlaceholderMeta[]>>;
    step_copy: AiOnboardingPlaceholderMeta[];
}

export interface AiOnboardingSystemPromptEntry {
    value: string | null;
    is_default: boolean;
    default: string;
    placeholders: AiOnboardingPlaceholderMeta[];
}

export type AiOnboardingSystemPrompts = Partial<
    Record<AiOnboardingSystemPromptType, AiOnboardingSystemPromptEntry>
>;

export interface AiOnboardingDefaultsResponse {
    steps: unknown[];
    system_prompts: Record<
        AiOnboardingSystemPromptType,
        { template: string; placeholders: AiOnboardingPlaceholderMeta[] }
    >;
    placeholder_guide: AiOnboardingPlaceholderGuide;
    opening: Record<string, string>;
    transition_to_location: Record<string, string>;
}

export type AiOnboardingPreviewMode = 'copy' | 'ai_generated';

export interface AiOnboardingPreviewResponse {
    step_key: string;
    kind: AiOnboardingStepKind;
    preview_mode: AiOnboardingPreviewMode;
    field: string;
    locale: 'fa' | 'en';
    template: string;
    rendered: string;
    step_instructions: string | null;
}

export interface AdminBroadcast {
    id: number;
    title: string | null;
    body: string;
    media_ref: string | null;
    media_kind: 'Image' | 'Video' | null;
    media_mime: string | null;
    segment: AdminBroadcastSegment | null;
    status: BroadcastStatus;
    recipient_count: number;
    sent_count: number;
    failed_count: number;
    created_by: number | null;
    scheduled_at: string | null;
    sent_at: string | null;
    created_at: string;
}

export interface AdminBroadcastSegment {
    inactive_for_days?: number | null;
    active_within_days?: number | null;
    onboarding_completed?: boolean | null;
    exclude_banned?: boolean;
    exclude_deleted?: boolean;
    exclude_suspended?: boolean;
}

export interface AdminCreateBroadcastRequest {
    title?: string | null;
    body: string;
    media_ref?: string | null;
    segment?: AdminBroadcastSegment | null;
    scheduled_at?: string | null;
}

export interface AdminBroadcastMediaUploadResult {
    media_ref: string;
    media_kind: string;
    mime_type: string;
    size_bytes: number;
    media_url: string | null;
}

export interface AdminMemberSendMessageRequest {
    body: string;
    media_ref?: string | null;
}

export interface AdminWalletAdjustmentRequest {
    amount: number;
    note?: string;
}

export interface AdminMemberActionRequest {
    reason?: string;
}

export interface AdminMemberDeleteRequest {
    reason: string;
}


export interface AdminSetCoinRateRequest {
    irr_per_coin: number;
    effective_at?: string;
}

export interface AdminUpdateFeaturePricesRequest {
    reveal_random_match_profile_coins?: number;
    discovery_boost_coins?: number;
    verification_reward_coins?: number;
    profile_completion_reward_coins?: number;
    chat_request_to_member_coins?: number;
    chat_request_to_verified_member_coins?: number;
    chat_request_accept_to_member_coins?: number;
    chat_request_accept_to_verified_member_coins?: number;
    chat_request_accept_gender_exempt?: Gender[];
    random_match_queue_join_coins?: number;
    direct_message_to_member_coins?: number;
    direct_message_to_verified_member_coins?: number;
    direct_message_to_member_coins_by_gender?: Record<'Male' | 'Female' | 'Other', number>;
    direct_message_to_verified_member_coins_by_gender?: Record<'Male' | 'Female' | 'Other', number>;
    ai_match_unlock_profile_coins?: number;
    tag_pair_match_run_coins?: number;
    like_send_coins_by_gender?: Record<'Male' | 'Female' | 'Other', number>;
    like_unlock_coins_by_gender?: Record<'Male' | 'Female' | 'Other', number>;
    profile_view_unlock_coins_by_gender?: Record<'Male' | 'Female' | 'Other', number>;
    truth_or_dare_start_coins?: number;
    truth_or_dare_queue_join_coins?: number;
    chat_ai_suggest_message_coins?: number;
    truth_or_dare_ai_ask_coins?: number;
    member_search_base_coins?: number;
    random_match_filters?: { filter_type_id: number; coin_cost: number }[];
    member_search_filters?: { filter_type_id: number; coin_cost: number }[];
}

export interface AdminTruthOrDareCategory {
    id: number;
    code: string;
    name_en: string;
    name_fa: string;
    sort_order: number;
    is_active: boolean;
}

export interface AdminTruthOrDareQuestion {
    id: number;
    category_id: number;
    category?: {
        id: number;
        code: string;
        name_en: string;
        name_fa: string;
    };
    content_en: string;
    content_fa: string;
    is_active: boolean;
    created_at?: string | null;
    updated_at?: string | null;
}

export interface AdminTruthOrDareQuestionRequest {
    category_id: number;
    content_en: string;
    content_fa: string;
    is_active?: boolean;
    category_code?: string;
}

export interface AdminTruthOrDareImportResult {
    imported: number;
    skipped: number;
}

export type ProductFeatureCode =
    | 'random_match'
    | 'discovery'
    | 'direct_chat'
    | 'ai_match'
    | 'tag_pair_match'
    | 'member_search'
    | 'likes'
    | 'profile_views'
    | 'anonymous_link'
    | 'chat_ai_suggest'
    | 'games'
    | 'support';

export type ProductGameCode = 'truth_or_dare' | 'truth_or_dare_ai_ask' | 'quiz_battle';

export interface AdminFeatureFlags {
    features: Record<ProductFeatureCode, boolean>;
}

export interface AdminGamesFlags {
    games: Record<ProductGameCode, boolean>;
}

export interface AdminBetaUser {
    id: number;
    display_name: string | null;
    verification_status: string | null;
    account_status: string;
    is_beta: boolean;
    platforms?: { platform: string; external_user_id: string }[];
}

export interface SyncBetaUsersResponse {
    user_ids: number[];
}

export type PaginatedAdminBetaUsers = Paginated<AdminBetaUser>;

export interface AdminAdmin {
    id: number;
    display_name: string | null;
    email: string | null;
    phone: string | null;
    telegram_username: string | null;
    telegram_external_user_id: string | null;
    account_status: string | null;
    is_admin: boolean;
    platforms?: { platform: string; external_user_id: string }[];
    created_at: string | null;
    updated_at: string | null;
}

export interface RevokeAdminResponse {
    self_revoked: boolean;
    admin: AdminAdmin | null;
}

export type PaginatedAdminAdmins = Paginated<AdminAdmin>;

export type PaginatedAdminMembers = Paginated<AdminMemberSummary>;
export type PaginatedAdminMemberReview = Paginated<AdminMemberReviewItem>;
export type PaginatedAdminFaceDetectionMembers = Paginated<AdminFaceDetectionMember>;
export type PaginatedAdminReports = Paginated<AdminReport>;
export type PaginatedAdminBroadcasts = Paginated<AdminBroadcast>;
export type PaginatedAdminMemberSessions = Paginated<AdminMemberSessionRow>;
export type PaginatedAdminWalletTransactions = Paginated<AdminWalletTransaction>;
export type PaginatedAdminMemberLikes = Paginated<AdminMemberLikeRow> & {
    summary: AdminMemberLikesSummary;
};
export type PaginatedAdminMemberProfileViews = Paginated<AdminMemberProfileViewRow> & {
    summary: AdminMemberProfileViewsSummary;
};
export type PaginatedAdminMemberChatMessages = Paginated<AdminMemberChatMessage>;

