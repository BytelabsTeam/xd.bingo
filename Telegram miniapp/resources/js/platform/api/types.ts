import type { PartnerPresence } from '@/features/chat/types';

export interface ApiEnvelope<T = unknown> {
    success: boolean;
    data?: T;
    message?: string;
    errors?: Record<string, string[]>;
    code?: string;
    params?: Record<string, unknown>;
    debug?: DebugPayload;
}

export interface DebugPayload {
    exception?: string;
    file?: string;
    line?: number;
    trace?: Array<{ file?: string; line?: number; class?: string; type?: string; function?: string }>;
    dumps?: Array<{ label?: string; type?: string; text?: string }>;
}

export interface LocationRef {
    id?: number;
    name_en: string;
    name_fa: string;
}

export interface ProfilePhoto {
    id: number;
    url: string;
    sort_order: number;
    is_primary: boolean;
    face_detected: boolean | null;
    analysis_pending: boolean;
}

export interface UserProfile {
    user_id?: number;
    display_name?: string;
    first_name?: string;
    last_name?: string;
    gender?: string;
    gender_label?: string;
    birth_year?: number;
    birth_month?: number;
    birth_day?: number;
    province?: LocationRef;
    city?: LocationRef;
    avatar_url?: string;
    has_custom_avatar?: boolean;
    is_verified?: boolean;
    is_complete?: boolean;
    has_gender_selected?: boolean;
    age?: number;
    height?: number | null;
    bio?: string | null;
    /**
     * Contract 7.1.0 — relationship intent enum, or null for legacy members.
     * `Marriage` | `LongTerm` | `ShortTerm` | `Casual` | `Friendship` | `Undecided`
     */
    looking_for?: string | null;
    /**
     * Contract 7.2.0 — optional lifestyle / more-about-me fields
     * (stored in `user_more_infos`, not on `users`).
     */
    more_info?: UserMoreInfo | null;
    /** Core v3.8.0 — AI-owned blurb (who the member is). Not PATCH-able. */
    self_text?: string | null;
    /** Core v3.8.0 — AI-owned blurb (who they want to meet). Not PATCH-able. */
    desired_text?: string | null;
    /**
     * Admin-curated own-tag picks (contract 2.29.0+). Public surfaces use slim
     * OwnTagPublic (`id`, `name`, `category`, `tag_id`) — contract 4.0.0+.
     * Contract 11.0.0: v2 enrichment badge (bio, height, all more_info, Self tags per type, primary photo).
     */
    own_tags?: OwnTag[];
    /**
     * Collectable Desired chips on own GET /profile (contract 6.6.0+).
     * Includes AI defaults. Not on PublicProfile / Discovery.
     */
    desired_tags?: OwnTag[];
    own_tags_max_per_user?: number;
    /** Core 3.13.0+ — last profile-completion version that earned the bonus. */
    profile_completion_version?: number | null;
    photos?: ProfilePhoto[];
    /** Contract 7.3.0 — primary gallery photo exists with a detectable face. */
    primary_face_ready?: boolean;
    onboarding_completed?: boolean;
    onboarding_tag_restart_available?: boolean;
    onboarding_tag_restart_used_at?: string | null;
    is_admin?: boolean;
    is_beta?: boolean;
    /** Core 5.13.0 — Break: excluded from discovery / search / AI Match. */
    break_enabled?: boolean;
    /** Core 5.13.0 — active Discovery Boost expiry (ISO8601), or null. */
    boost_expires_at?: string | null;
    /** Core v3.3.0 — ever had a real DirectChat/RandomMatch session. */
    has_chat?: boolean;
    /** Core v3.5.0 — HTTP snapshot of online / last seen (privacy-redacted). */
    presence?: PartnerPresence;
    /** Core v3.4.0 — viewer's DirectChat session with this member (Active/Ended), or null. */
    chat_session_id?: number | null;
    /** Core 5.14.0 — viewer already liked this member. */
    liked?: boolean;
    /** Chat partner surfaces (2.17.0+) — `Deleted` when the account was removed. */
    account_status?: string;
}

/** Contract 7.2.0 — optional lifestyle fields on Profile / PublicProfile. */
export interface UserMoreInfo {
    job: string | null;
    education: string | null;
    field_of_study: string | null;
    exercise: string | null;
    drinking: string | null;
    smoking: string | null;
}

export interface MoreInfoOption {
    id: string;
    label: string;
}

export interface MoreInfoEnumCatalog {
    selection_mode: 'single';
    nullable: boolean;
    options: MoreInfoOption[];
}

export interface MoreInfoTextFieldMeta {
    max_length: number;
    nullable: boolean;
}

/** Response of GET /profile/more-info/options (contract 7.2.0). */
export interface ProfileMoreInfoOptions {
    education: MoreInfoEnumCatalog;
    exercise: MoreInfoEnumCatalog;
    drinking: MoreInfoEnumCatalog;
    smoking: MoreInfoEnumCatalog;
    text_fields: {
        job: MoreInfoTextFieldMeta;
        field_of_study: MoreInfoTextFieldMeta;
    };
}

export interface ProfileTag {
    id: number;
    name: string;
    /** Raw Core field — mapCoreProfile normalizes this into `name`. */
    localized_name?: string;
    type?: string;
}

/** Slim / full catalog tag on the member profile (contract 2.29.0+ / 4.0.0 / 6.0.0). */
export interface OwnTag {
    /** Canonical static catalog id — use this for `own_tag_ids`, `desired_tag_ids`, search `tag_ids`. */
    id: number;
    name: string;
    category: string;
    /**
     * Deprecated alias of `id` (contract 6.0.0). Pre-6.0 this was the separate matching vocabulary id.
     * Prefer `id` only; never send this as a filter id unless it equals `id`.
     */
    tag_id?: number;
    /** Own Profile only — omitted on PublicProfile / Discovery (OwnTagPublic). */
    is_active?: boolean;
    sort_order?: number;
    /** Appearance facet link (contract 5.27.0+). */
    group_id?: number;
    group_slug?: string;
    /**
     * `tag_user` pivot source (contract 6.5.0+ / 6.6.0 Desired).
     * Null on catalog list endpoints. `UserOwn` = member-confirmed.
     */
    source?: string | null;
}

/** Appearance facet group from GET /own-tags (contract 5.27.0+). */
export interface OwnTagGroup {
    slug: string;
    name: string;
    selection_mode: 'single' | 'multi';
    min_selections: number;
    max_selections: number;
    is_required: boolean;
    /** Core gender: Male | Female; null/undefined = visible to all. */
    visible_to_gender?: string | null;
    sort_order: number;
    tags: OwnTag[];
}

export interface OwnTagsCatalogResponse {
    data: OwnTag[];
    max_per_user: number | null;
    categories: string[];
    /** Appearance facet groups (contract 5.27.0+). */
    groups?: OwnTagGroup[];
    /** Contract 6.6.0 — `Self` (default) or `Desired`. */
    assignment?: 'Self' | 'Desired';
    /** Opposite of member gender for Desired Appearance; null shows all groups. */
    partner_gender?: 'Male' | 'Female' | null;
}

/** GET/PUT `/profile/desired-tags` (contract 6.6.0). */
export interface DesiredTagsPayload {
    desired_tags: OwnTag[];
    /** Convenience id list (contract 6.6.0) — seed the picker from this when present. */
    desired_own_tag_ids: number[];
    partner_gender: 'Male' | 'Female' | null;
    max_per_user: number | null;
}

export interface ChatSessionRef {
    session_id: number;
    product_line?: string;
}

export interface ChatRequestRef {
    id: number;
    status?: string;
    status_label?: string;
    direction?: 'incoming' | 'outgoing';
    is_actionable?: boolean;
    can_cancel?: boolean;
    accept_cost?: number;
    counterparty?: UserProfile;
}

export interface ChatSessionPartner {
    user_id?: number | null;
    display_name?: string;
    visibility?: string;
    initial?: string;
    account_status?: string;
}

export interface ChatSessionItem {
    session_id: number;
    product_line?: string;
    product_line_label?: string;
    /** Contract 5.19.1 — authoritative chat_sessions.status. */
    status?: string;
    ended_at?: string | null;
    last_message_id?: number | null;
    last_message_preview?: string;
    last_message_at?: string | null;
    /** Legacy inbox denorm — not session Active/Ended. */
    is_active?: boolean;
    is_pinned?: boolean;
    is_muted?: boolean;
    unread_count?: number;
    last_message_is_mine?: boolean;
    unmatched?: boolean;
    unmatched_at?: string | null;
    partner?: ChatSessionPartner;
}

export interface UserListItem extends UserProfile {
    user_id: number;
    is_active_chat_partner?: boolean;
    chat_session_id?: number | null;
    chat_request?: ChatRequestRef | null;
    status_label?: string;
    /** When the member was blocked (ISO8601), from GET /safety/blocks. */
    blocked_at?: string | null;
}

export interface BootstrapData {
    profile?: UserProfile;
    profile_complete?: boolean;
    is_beta?: boolean;
    is_admin?: boolean;
    random_search_incomplete_profile_ack?: boolean;
    has_active_chat?: boolean;
    in_queue?: boolean;
    active_chat_partner_id?: number | null;
    /** @deprecated Chat requests removed from Mini App; kept for mapper backward-compat. */
    pending_incoming_requests?: number;
    /** @deprecated Chat requests removed from Mini App. */
    waiting_requests_count?: number;
    /** Visible received-likes count from bootstrap (contract 2.31.0+). */
    likes_received_count?: number;
    /** Visible received profile-views count from bootstrap (contract 6.9.0+). */
    profile_views_received_count?: number;
    /** Contract 7.0.0 — active subscription snapshot. */
    subscription?: PlanSubscriptionSnapshot | null;
    /** Contract 7.0.0 — queued downgrade until current ends_at. */
    scheduled?: PlanSubscriptionSnapshot | null;
    entitlements?: PlanEntitlementsMap;
    remaining_quotas?: PlanRemainingQuotas;
    max_profile_photos?: number;
    /** Contract 7.3.0 — ready for Discovery candidacy and social actions. */
    primary_face_ready?: boolean;
}

export interface PaginatedMeta {
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
    has_more?: boolean;
    next_cursor?: string | null;
}

/** Free Discovery browse filters (contract 6.10.0). Null = cleared / unfiltered. */
export interface DiscoveryFilters {
    age_min: number | null;
    age_max: number | null;
    province_id: number | null;
    city_id: number | null;
}

/** GET /discovery/meta (contract 8.0.0). Active feed: expires_at null; exhausted: cooldown TTL. */
export interface DiscoveryListMeta {
    period_id?: string;
    expires_at?: string | null;
    refresh_in_seconds?: number;
    page_size?: number;
    next_page_coins?: number;
    max_unlocked_page?: number;
    ranking_profile_name?: string | null;
    exhausted: boolean;
    filters: DiscoveryFilters | null;
}

/** Contract 7.0.0 — catalog / snapshot plan row. */
export interface SubscriptionPlanRef {
    id?: number;
    code: string;
    name: string;
    description?: string | null;
    is_free_tier: boolean;
    is_active?: boolean;
    sort_order: number;
}

export type PlanPriceDuration = '1_month' | '6_months' | '1_year';

export type PlanDiscountType = 'none' | 'percentage' | 'fixed';

/** One purchasable duration SKU under a plan (`plan_price_id` = `id`). */
export interface PlanPrice {
    id: number;
    duration: PlanPriceDuration | string;
    discount_type: PlanDiscountType | string;
    discount_value?: number | null;
    discount_percent: number | null;
    base_price_irr: number | null;
    discount_amount_irr: number | null;
    price_irr: number | null;
    is_purchasable: boolean;
    is_active: boolean;
    sort_order: number;
}

export type PlanEntitlementAccess = 'denied' | 'binary' | 'quota' | 'unlimited';

export interface PlanEntitlement {
    access: PlanEntitlementAccess | string;
    quota_limit?: number | null;
    quota_period?: string | null;
    limits_by_gender?: Record<string, number> | null;
}

export type PlanEntitlementsMap = Record<string, PlanEntitlement>;

/** Remaining units per feature key; `null` = unlimited / binary. */
export type PlanRemainingQuotas = Record<string, number | null>;

export type PlanSubscriptionSource = 'purchase' | 'admin' | 'reward' | string;

/** Active or scheduled subscription row from bootstrap / GET /plans/me. */
export interface PlanSubscriptionSnapshot {
    plan: SubscriptionPlanRef;
    starts_at: string | null;
    ends_at: string | null;
    source: PlanSubscriptionSource | null;
    status?: string | null;
    duration?: PlanPriceDuration | string | null;
}

/** Purchasable catalog plan (Free omitted). */
export interface SubscriptionPlan {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    is_free_tier: boolean;
    is_active: boolean;
    sort_order: number;
    prices: PlanPrice[];
    entitlements?: PlanEntitlementsMap;
}

/** Full GET /plans/me (and bootstrap plan slices) payload. */
export interface PlanMeSnapshot {
    subscription: PlanSubscriptionSnapshot | null;
    scheduled: PlanSubscriptionSnapshot | null;
    entitlements: PlanEntitlementsMap;
    remaining_quotas: PlanRemainingQuotas;
}

export type PlanGateCode = 'plan.access_denied' | 'plan.quota_exceeded';

export interface PlanGateInfo {
    code: PlanGateCode;
    feature?: string | null;
    limit?: number | null;
    used?: number | null;
    remaining?: number | null;
}

export type ScreenName = 'loading' | 'users' | 'profile' | 'edit' | 'own-tags' | 'desired-tags' | 'blocked' | 'likes' | 'plans' | 'payment-result' | 'referral' | 'settings' | 'faq' | 'privacy' | 'delete-account' | 'boost';

/** Core contract 6.7.0 — exit survey question kinds. */
export type AccountDeletionQuestionType = 'SingleChoice' | 'MultiChoice' | 'FreeText' | 'Scale';

export interface AccountDeletionQuestionOption {
    id: number;
    label_fa: string;
    sort_order: number;
}

export interface AccountDeletionQuestion {
    id: number;
    prompt_fa: string;
    type: AccountDeletionQuestionType;
    sort_order: number;
    scale_min: number | null;
    scale_max: number | null;
    options: AccountDeletionQuestionOption[];
}

export interface AccountDeletionSurvey {
    confirmation_phrase: string;
    questions: AccountDeletionQuestion[];
}

export interface AccountDeletionAnswerInput {
    question_id: number;
    option_ids?: number[];
    free_text?: string;
    scale_value?: number;
}

export interface AccountDeletionResult {
    account_status: 'Deleted';
    deleted_at: string;
    deletion_reason: 'self_delete';
}
export type HomeTab = 'users' | 'incoming' | 'outgoing';

export type PaymentStatus = 'Pending' | 'Paid' | 'Failed' | 'Expired' | 'Canceled';

export interface PurchaseInitiateResponse {
    payment_id: number;
    redirect_url: string | null;
    status: PaymentStatus;
}

export interface Payment {
    id: number;
    status: PaymentStatus;
    gateway?: string | null;
    amount_irr: number | null;
    plan_price_id: number | null;
    payment_link?: string | null;
    return_url?: string | null;
    paid_at: string | null;
}

export type ReferralInviteStatus = 'Invited' | 'Qualified' | 'Rewarded';

export interface ReferralCode {
    referral_code: string;
    share_url: string | null;
    share_urls: Partial<Record<'Web' | 'Telegram' | 'Bale' | 'Rubika', string>>;
    referral_status?: ReferralInviteStatus | null;
    referral_status_label?: string | null;
}

export type ReferralMilestoneKey = 'pro' | 'plus' | 'ultra';

export interface ReferralNextMilestone {
    milestone_key: ReferralMilestoneKey;
    plan_code: ReferralMilestoneKey;
    threshold: number;
    remaining: number;
}

export interface ReferralMilestoneItem {
    milestone_key: ReferralMilestoneKey;
    threshold: number;
    plan_code: ReferralMilestoneKey;
    duration: string;
    claimed: boolean;
    granted: boolean;
    claimed_at: string | null;
}

export interface ReferralHubPreview {
    referral_code: string;
    share_url: string | null;
    share_urls: Partial<Record<'Web' | 'Telegram' | 'Bale' | 'Rubika', string>>;
    qualified_count: number;
    next_milestone: ReferralNextMilestone | null;
}

export interface ReferralInvite {
    user_id: number;
    display_name: string | null;
    status: ReferralInviteStatus | null;
    status_label: string | null;
    invited_at: string | null;
    qualified_at: string | null;
    rewarded_at: string | null;
}

/** Contract 10.0.0 — milestone plan rewards (replaces total_coins_earned plan-days). */
export interface ReferralRewardsSummary {
    qualified_count: number;
    program_started_at: string | null;
    milestones: ReferralMilestoneItem[];
    next_milestone: ReferralNextMilestone | null;
}

export interface Province {
    id?: number;
    name_en: string;
    name_fa: string;
}

export interface City {
    id?: number;
    name_en: string;
    name_fa: string;
}

export interface BotPreviewMessage {
    text: string;
    from: 'user' | 'bot';
}

export interface BotPreviewData {
    state?: string;
    reply_keyboard?: string[][];
    inline_keyboard?: Array<Array<{ text: string; callback_data: string }>>;
    messages?: BotPreviewMessage[];
}

/* ── AI onboarding (PLATFORM_INTEGRATION.md §2.1) ──
   These mirror Core's `AiOnboardingStatus` / `UserProfilePhoto` contracts field-for-field.
   Nothing about *which* fields exist or what they mean is invented here — only how
   they're rendered is up to the frontend. */

export interface AiOnboardingMessage {
    role: 'user' | 'assistant';
    content: string;
    content_type?: 'text' | 'image';
    photo_url?: string;
}

export interface AiOnboardingTag {
    id: number;
    name: string;
    localized_name?: string;
    type: string;
}

export interface AiOnboardingPhoto {
    id: number;
    url: string;
    sort_order: number;
    is_primary: boolean;
    face_detected: boolean | null;
    analysis_pending: boolean;
}

export interface AiOnboardingPendingLocation {
    city_name?: string;
    province_name?: string;
    country_name?: string;
}

export interface AiOnboardingChoiceOption {
    id: string;
    label: string;
}

/** Contract 5.29.0 — chip payload while `conversation_phase === self_appearance`. */
export interface AiOnboardingAppearanceOption {
    own_tag_id: number;
    label: string;
}

export interface AiOnboardingAppearanceSelection {
    group_slug: string;
    group_name?: string;
    selection_mode: 'single' | 'multi';
    min_selections: number;
    max_selections: number;
    free_text_allowed: boolean;
    options: AiOnboardingAppearanceOption[];
}

/** Contract 7.1.0 — chip payload while `conversation_phase === looking_for`. */
export interface AiOnboardingLookingForOption {
    id: string;
    label: string;
}

export interface AiOnboardingLookingForOptions {
    selection_mode: 'single' | 'multi';
    min_selections: number;
    max_selections: number;
    free_text_allowed: boolean;
    options: AiOnboardingLookingForOption[];
}

export interface AiOnboardingMatchCandidate {
    id: number;
    display_name: string | null;
    gender?: string | null;
    age: number | null;
    /** Core sends the plain location fields `city` / `province`. */
    city?: string | null;
    province?: string | null;
    bio?: string | null;
    avatar_url?: string | null;
    primary_photo_url?: string | null;
    /** Slim catalog picks on the candidate (contract 4.0.0+). */
    own_tags?: OwnTag[];
    match_score?: number;
    // ── Back-compat aliases (older Core builds) ──
    city_name?: string;
    province_name?: string;
    /** @deprecated 4.0.0 — prefer `own_tags`. */
    tags?: { self?: AiOnboardingTag[] };
    /** @deprecated 4.0.0 — prefer `own_tags`. */
    self_tags?: AiOnboardingTag[];
}

export interface AiOnboardingMatchPreviewFeedback {
    completed: boolean;
    no_candidates: boolean;
    /** 0-based index of the next candidate to show (matches Core's actual field name). */
    current_index: number;
    total: number;
}

export interface AiOnboardingMatchPreview {
    estimate: number | null;
    candidates: AiOnboardingMatchCandidate[];
    feedback: AiOnboardingMatchPreviewFeedback;
}

export interface AiOnboardingStatus {
    session_id: number | null;
    status: 'InProgress' | 'Completed' | 'Abandoned' | null;
    onboarding_completed: boolean;
    completed?: boolean;
    conversation_phase: string | null;
    missing_requirements: string[];
    messages: AiOnboardingMessage[];
    last_reply: string | null;
    pending_replies?: string[];
    pending_location: AiOnboardingPendingLocation | null;
    awaiting_location_confirmation: boolean;
    quick_replies: string[];
    /** Multi-select reply chips for tag_collection (contract 3.6.0+). */
    choice_options?: AiOnboardingChoiceOption[];
    /**
     * Deterministic Self Appearance chips (contract 5.29.0+).
     * Non-null only when `conversation_phase` is `self_appearance`.
     * Submit via `POST /messages` with `{ own_tag_ids }` (no free text).
     */
    appearance_selection?: AiOnboardingAppearanceSelection | null;
    /**
     * Looking-for chips (contract 7.1.0+).
     * Non-null only when `conversation_phase` is `looking_for`.
     * Submit via `POST /messages` with `{ looking_for }` (no free text).
     */
    looking_for_options?: AiOnboardingLookingForOptions | null;
    nearby_match_estimate: number | null;
    photos: AiOnboardingPhoto[];
    photo_step_active: boolean;
    photo_skippable: boolean;
    photo_skipped: boolean;
    /** Contract 7.3.0 — primary gallery photo has a detectable face. */
    primary_face_ready?: boolean;
    /** Gallery cap from Core `ai_onboarding_max_photos` (default 6). */
    max_photos?: number;
    behavior_synthesis_pending: boolean;
    /** Core v3.8.0 — profile self/desired text synthesis after tag extraction. */
    profile_text_synthesis_pending?: boolean;
    match_preview: AiOnboardingMatchPreview | null;
    tags: { self: AiOnboardingTag[]; desired: AiOnboardingTag[] };
    /** Contract 4.0.0+ — AI blurbs while finishing onboarding. */
    self_text?: string | null;
    desired_text?: string | null;
    /** Contract 4.0.0+ — slim own-tag picks when present on status. */
    own_tags?: OwnTag[];
    ai_provider?: string | null;
    session_kind?: 'initial' | 'tag_restart' | 'admin_forced';
    tag_restart_available?: boolean;
}

export interface AiOnboardingMatchFeedbackResponse extends AiOnboardingStatus {}

export interface AiOnboardingSkipPhotoResponse extends AiOnboardingStatus {}

export interface AiOnboardingPhotoRejection {
    index: number;
    reason: string;
    photo_id?: number | null;
}

/** Non-persisting MediaPipe result row (contract 5.28.0). */
export interface FaceDetectResult {
    index: number;
    face_detected: boolean;
    error?: 'timeout' | 'detector_unavailable' | string;
}

export interface DetectFacesResponse {
    results: FaceDetectResult[];
}

export interface AiOnboardingPhotoMutationResponse {
    /** Single-photo (legacy) uploads return `photo`; multi-photo uploads return `photos`. */
    photo?: AiOnboardingPhoto;
    photos?: AiOnboardingPhoto[];
    rejected?: AiOnboardingPhotoRejection[];
    status: AiOnboardingStatus;
}

export interface AiOnboardingTelegramImportResponse extends Omit<AiOnboardingPhotoMutationResponse, 'status'> {
    imported: boolean;
    /**
     * @deprecated Contract 7.3.0 — Platform no longer blocks import on no-face.
     * Kept so older payloads still type-check.
     */
    face_preflight_rejected?: boolean;
    /** Present on successful Core multipart upload; omitted on empty degrade (no retired status HTTP). */
    status?: AiOnboardingStatus;
}

/** Result of an onboarding picker confirm — used to clean local selection state. */
export interface OnboardingPhotoImportResult {
    submittedTelegramIndices: number[];
    rejectedTelegramIndices: number[];
    /** Indexes into the submitted gallery `files` array that failed face detection. */
    rejectedLocalIndexes: number[];
    hadRejections: boolean;
    importedAnything: boolean;
    /**
     * When true, keep non-rejected TG/local tiles selected in the picker
     * (preflight blocked persist — user retries Save with remaining photos).
     */
    keepAcceptedInPicker: boolean;
}

/** One selectable Telegram profile-photo preview in the onboarding photo picker. */
export interface TelegramPhotoPreview {
    index: number;
    preview_data_url: string;
}

export interface AiOnboardingTelegramCheckResponse {
    available: boolean;
    photos: TelegramPhotoPreview[];
}
