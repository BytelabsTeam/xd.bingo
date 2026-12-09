export type Platform = 'Bale' | 'Telegram' | 'Web';
export type Gender = 'Male' | 'Female' | 'Other';

export type LookingFor =
    | 'Marriage'
    | 'LongTerm'
    | 'ShortTerm'
    | 'Casual'
    | 'Friendship'
    | 'Undecided';
export type VerificationStatus = 'Unverified' | 'Verified';
export type MatchPreference = 'Anyone' | 'MaleOnly' | 'FemaleOnly';
export type MessageContentType = 'Text' | 'Media' | 'System';
export type MediaKind = 'Image' | 'Voice' | 'Video' | 'Document';
export type MediaViewMode = 'Normal' | 'TimedCountdown' | 'ViewOnce';
export type MediaState = 'available' | 'locked' | 'open' | 'expired';
export type MediaRecipientState = 'pending' | 'open' | 'expired';
export type ChatSessionStatus = 'Searching' | 'Active' | 'Ended';
export type ChatProductLine =
    | 'AnonymousLink'
    | 'RandomMatch'
    | 'DirectRequest'
    | 'DirectChat'
    | 'Game'
    | 'Support';
export type ProfileVisibility = 'Anonymous' | 'Revealed';
export type OnlineStatusVisibility = 'Everybody' | 'Nobody';
export type LastSeenBucket = 'Recently' | 'WeekAgo' | 'LongAgo';

export interface PartnerPresence {
    visibility: OnlineStatusVisibility;
    is_online: boolean;
    last_seen_at: string | null;
    last_seen_bucket: LastSeenBucket | null;
    online_expires_at?: string | null;
}

export interface ChatPartner {
    id: number;
    display_name: string | null;
    visibility: ProfileVisibility;
    presence?: PartnerPresence | null;
    avatar_url?: string | null;
    gender?: Gender | null;
}
export type DiscoveryListSlot =
    | 'Newcomer'
    | 'Organic'
    | 'VerifiedBoost'
    | 'PaidBoost'
    | 'ActiveNow'
    | 'Saturated'
    | 'Recommended'
    | 'FreshFace';

export interface DiscoveryFilters {
    age_min: number | null;
    age_max: number | null;
    province_id: number | null;
}

export interface DiscoveryListMeta {
    period_id: string;
    expires_at: string | null;
    refresh_in_seconds: number;
    page_size: number;
    next_page_coins?: number;
    max_unlocked_page: number;
    ranking_profile_name?: string | null;
    exhausted: boolean;
    filters: DiscoveryFilters | null;
}

export interface DiscoveryMemberCard {
    id: number;
    display_name: string | null;
    gender: Gender | null;
    birth_date: string | null;
    verification_status: VerificationStatus;
    bio: string | null;
    self_text?: string | null;
    desired_text?: string | null;
    avatar_path: string | null;
    province: Province | null;
    city: City | null;
    own_tags?: OwnTagPublic[];
    slot_type: DiscoveryListSlot;
    is_active_now: boolean;
    has_chat: boolean;
    chat_session_id: number | null;
    presence?: PartnerPresence | null;
    /** Whether the authenticated viewer already liked this member. */
    liked: boolean;
}

export interface DiscoveryListPage {
    page: number;
    page_size: number;
    items: DiscoveryMemberCard[];
    has_more: boolean;
    charged: boolean;
    period_id: string;
    expires_at: string | null;
    exhausted: boolean;
    filters: DiscoveryFilters | null;
}

export interface DiscoveryExhaustedResult {
    exhausted: boolean;
    period_id: string;
    expires_at: string;
    refresh_in_seconds: number;
}

export interface Member {
    id: number;
    display_name: string | null;
    gender: Gender | null;
    birth_date: string | null;
    province_id: number | null;
    city_id: number | null;
    bio: string | null;
    avatar_path: string | null;
    verification_status: VerificationStatus;
    active_platform: Platform | null;
    referral_code: string;
    onboarding_completed: boolean;
    onboarding_tag_restart_used_at?: string | null;
    onboarding_tag_restart_available?: boolean;
    is_admin?: boolean;
    is_beta?: boolean;
    is_support?: boolean;
    platforms?: { platform: Platform; linked_at: string | null }[];
}

export interface AccountLoginResponse {
    token: string;
    member: Member;
}

export interface Province {
    id: number;
    name: string;
    slug: string;
}

export interface City {
    id: number;
    province_id: number;
    name: string;
    slug: string;
}

export interface OwnTag {
    id: number;
    name: string;
    category: TagType;
    group_id?: number | null;
    group_slug?: string | null;
    tag_id: number;
    is_active: boolean;
    sort_order: number;
    /** Pivot source on assigned chips; null on catalog lists. */
    source?: string | null;
}

export type OwnTagGroupSelectionMode = 'single' | 'multi';

export interface OwnTagGroup {
    id: number;
    slug: string;
    name: string;
    category: TagType;
    selection_mode: OwnTagGroupSelectionMode;
    min_selections: number;
    max_selections: number;
    is_required: boolean;
    visible_to_gender: Gender | null;
    sort_order: number;
    tags?: OwnTag[];
}

/** Slim own-tag shape on PublicProfile / Discovery / onboarding status (contract 4.0.0+). */
export interface OwnTagPublic {
    id: number;
    name: string;
    category: TagType;
    tag_id: number;
}

export interface Profile {
    id: number;
    display_name: string | null;
    gender: Gender | null;
    looking_for: LookingFor | null;
    birth_date: string | null;
    height: number | null;
    more_info?: UserMoreInfo | null;
    province: Province | null;
    city: City | null;
    bio: string | null;
    self_text?: string | null;
    desired_text?: string | null;
    avatar_path: string | null;
    photos?: UserProfilePhoto[];
    primary_face_ready?: boolean;
    own_tags?: OwnTag[];
    /** Collectable Desired chips on own profile (contract 6.6.0+; includes AI Desired). */
    desired_tags?: OwnTag[];
    own_tags_max_per_user?: number | null;
    verification_status: VerificationStatus;
    onboarding_completed: boolean;
    onboarding_tag_restart_used_at?: string | null;
    onboarding_tag_restart_available?: boolean;
}

export type PaymentStatus = 'Pending' | 'Paid' | 'Failed' | 'Expired' | 'Canceled';

export interface Payment {
    id: number;
    gateway: string;
    status: PaymentStatus;
    plan_price_id: number | null;
    base_amount_irr: number;
    discount_type: string | null;
    discount_value: number;
    discount_amount_irr: number;
    amount_irr: number;
    payment_link: string | null;
    return_url: string | null;
    paid_at: string | null;
    created_at: string;
    meta?: Record<string, unknown> | null;
}

export interface PurchaseInitiateResponse {
    payment_id: number;
    redirect_url: string | null;
    status: PaymentStatus;
}

export interface FilterChargeLine {
    filter: string;
    label: string;
    coins?: number;
    filter_type_id?: number;
    filter_value?: Record<string, unknown>;
}

export interface DirectChatGate {
    status: 'pending' | 'accepted' | 'rejected';
    initiator_id: number | null;
    viewer_is_initiator: boolean;
    can_compose: boolean;
    show_resend_cta: boolean;
    show_accept_prompt: boolean;
}

export interface ChatSession {
    id: number;
    product_line: ChatProductLine;
    status: ChatSessionStatus;
    started_at: string | null;
    ended_at: string | null;
    last_message_at?: string | null;
    partner: ChatPartner | null;
    matched_via_like?: boolean;
    unmatched?: boolean;
    unmatched_at?: string | null;
    direct_chat_gate?: DirectChatGate | null;
}

export interface ChatMessageReplyPreview {
    id: number;
    sender_id: number | null;
    content_type: MessageContentType;
    body: string | null;
    media_ref: string | null;
}

export interface ChatMessageReactionGroup {
    emoji: string;
    count: number;
    reacted?: boolean;
    includes_me?: boolean;
}

export interface ChatMessageDeliveryError {
    delivery: 'webhook_failed';
}

export type ChatSendStatus = 'pending' | 'sent' | 'failed';

export interface ChatMessageAccepted {
    client_message_id: string;
    session_id: number;
    status: 'accepted';
}

export interface ChatMessagePersistedPayload {
    client_message_id: string;
    id: number;
    session_id: number;
    sender_id?: number | null;
    content_type?: MessageContentType;
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
    reply_to_message_id?: number | null;
    reply_to?: ChatMessageReplyPreview | null;
    created_at?: string | null;
    edited_at?: string | null;
    is_edited?: boolean;
}

export interface ChatMessageDeletedPayload {
    session_id: number;
    message_id: number | null;
    client_message_id: string | null;
    deleted_by_user_id: number;
    deleted_at: string;
}

export interface ChatMessage {
    id: number | null;
    session_id: number;
    sender_id: number | null;
    content_type: MessageContentType;
    body: string | null;
    media_ref: string | null;
    media_kind?: MediaKind | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
    media_state?: MediaState | null;
    media_recipient_state?: MediaRecipientState | null;
    media_url?: string | null;
    thumbnail_url?: string | null;
    system_event: string | null;
    metadata?: ChatMessageGameMetadata | Record<string, unknown> | null;
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    reply_to?: ChatMessageReplyPreview | null;
    reactions?: ChatMessageReactionGroup[];
    read_state?: 'sent' | 'read';
    is_read?: boolean;
    created_at: string;
    /** ISO8601 when the message body/caption was last edited. */
    edited_at?: string | null;
    /** Convenience flag; true when edited_at is set. */
    is_edited?: boolean;
    /** Client-generated id echoed by API/WS for optimistic send matching. */
    client_message_id?: string;
    /** Client-only outbound send lifecycle (pending until WS echo). */
    send_status?: ChatSendStatus;
    send_error?: string | null;
    /** Present on 201 when sync partner webhook delivery failed; message is still stored. */
    error?: ChatMessageDeliveryError;
}

export interface ChatInboxItem {
    session_id: number;
    product_line: ChatProductLine;
    /** Contract 5.19.1 — authoritative chat_sessions.status. */
    status?: ChatSessionStatus | null;
    ended_at?: string | null;
    last_message_at: string | null;
    last_message_id: number | null;
    last_message_preview: string | null;
    unread_count: number;
    last_message_is_mine: boolean;
    last_message_read_state: 'sent' | 'read' | null;
    last_message_reactions_summary: ChatMessageReactionGroup[];
    partner: ChatPartner;
    /** Legacy inbox denorm — not session Active/Ended. */
    is_active: boolean;
    is_pinned: boolean;
    pinned_at: string | null;
    is_muted: boolean;
    muted_at: string | null;
    matched_via_like?: boolean;
    unmatched?: boolean;
    unmatched_at?: string | null;
}

export type RandomMatchState = 'none' | 'searching' | 'matched';

export interface RandomMatchStatus {
    state: RandomMatchState;
    queue: {
        id: number;
        match_preference: MatchPreference | null;
        joined_at: string;
    } | null;
    session: {
        id: number;
        status: ChatSessionStatus;
        partner: ChatPartner | null;
    } | null;
}

export interface RandomMatchJoinResult {
    queue: {
        id: number;
        status: string;
        match_preference: MatchPreference | null;
        age_min: number | null;
        age_max: number | null;
        filter_province_id: number | null;
        filter_city_id: number | null;
        joined_at: string;
    };
    filter_charges?: FilterChargeLine[];
    total_charged?: number;
}

export interface PaginationLinks {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
}

export interface PaginationMeta {
    current_page: number;
    from: number | null;
    last_page: number;
    path: string;
    per_page: number;
    to: number | null;
    total: number;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLinks;
    meta: PaginationMeta;
}

export interface ValidationError {
    message: string;
    errors?: Record<string, string[]>;
}

export interface PlanQuotaExceededError {
    message: string;
    code: 'plan.quota_exceeded';
    params?: {
        feature?: string;
        limit?: number;
        used?: number;
        remaining?: number;
    };
}

export interface PlanAccessDeniedError {
    message: string;
    code: 'plan.access_denied';
    params?: {
        feature?: string;
    };
}

export interface ProfileUpdateRequest {
    display_name?: string;
    gender?: Gender;
    looking_for?: LookingFor;
    birth_date?: string;
    province_id?: number;
    city_id?: number;
    bio?: string | null;
    avatar_path?: string | null;
    height?: number | null;
    own_tag_ids?: number[];
    onboarding_completed?: boolean;
    /** Contract 7.2.0+ — optional lifestyle extras (also accepted nested under more_info). */
    job?: string | null;
    education?: string | null;
    field_of_study?: string | null;
    exercise?: string | null;
    drinking?: string | null;
    smoking?: string | null;
    more_info?: UserMoreInfo;
}

/** Optional lifestyle extras — contract 7.2.0+ */
export interface UserMoreInfo {
    job: string | null;
    education: string | null;
    field_of_study: string | null;
    exercise: string | null;
    drinking: string | null;
    smoking: string | null;
}

export interface ProfileMoreInfoOption {
    id: string;
    label: string;
}

export interface ProfileMoreInfoEnumGroup {
    selection_mode: 'single';
    nullable: boolean;
    options: ProfileMoreInfoOption[];
}

export interface ProfileMoreInfoOptions {
    education: ProfileMoreInfoEnumGroup;
    exercise: ProfileMoreInfoEnumGroup;
    drinking: ProfileMoreInfoEnumGroup;
    smoking: ProfileMoreInfoEnumGroup;
    text_fields: {
        job: { max_length: number; nullable: boolean };
        field_of_study: { max_length: number; nullable: boolean };
    };
}

/** Dedicated Desired (partner-preference) tags payload — contract 6.6.0+ */
export interface DesiredTagsPayload {
    desired_tags: OwnTag[];
    /** Convenience id list for chip seeding (same order as desired_tags). */
    desired_own_tag_ids: number[];
    partner_gender: Gender | null;
    max_per_user: number | null;
}

export interface DesiredTagsUpdateRequest {
    desired_own_tag_ids: number[];
}

export interface RandomMatchJoinRequest {
    match_preference?: MatchPreference | null;
    age_min?: number | null;
    age_max?: number | null;
    filter_province_id?: number | null;
    filter_city_id?: number | null;
    desired_tag_ids?: number[] | null;
}

export type TagType =
    | 'Appearance'
    | 'Personality'
    | 'Habits'
    | 'Lifestyle'
    | 'Interests'
    | 'Values'
    | 'Behavior';

export interface Tag {
    id: number;
    name: string;
    localized_name?: string;
    translations?: Record<string, string>;
    type: string;
}

export interface UserProfilePhoto {
    id: number;
    url: string;
    sort_order: number;
    is_primary: boolean;
    face_detected: boolean | null;
    analysis_pending: boolean;
}

/** Alias used by profile gallery APIs (contract 7.3.0). */
export type ProfilePhoto = UserProfilePhoto;

export interface AiOnboardingPendingLocation {
    city_name: string;
    province_name?: string;
    country_name: string;
}

export interface AiOnboardingChatMessage {
    role: string;
    content: string;
    content_type?: 'text' | 'image';
    photo_url?: string;
}

export interface AiOnboardingChoiceOption {
    id: string;
    label: string;
}

export interface AiOnboardingAppearanceSelectionOption {
    own_tag_id: number;
    label: string;
}

export interface AiOnboardingAppearanceSelection {
    group_slug: string;
    group_name: string;
    selection_mode: 'single' | 'multi' | string;
    min_selections: number;
    max_selections: number;
    free_text_allowed: boolean;
    options: AiOnboardingAppearanceSelectionOption[];
}

export interface AiOnboardingLookingForOption {
    id: LookingFor;
    label: string;
}

export interface AiOnboardingLookingForOptions {
    selection_mode: 'single' | string;
    min_selections: number;
    max_selections: number;
    free_text_allowed: boolean;
    options: AiOnboardingLookingForOption[];
}

export interface AiOnboardingMatchCandidate {
    id: number;
    display_name: string | null;
    gender?: string | null;
    looking_for?: LookingFor | null;
    age?: number | null;
    province?: string | null;
    city?: string | null;
    bio?: string | null;
    avatar_url?: string | null;
    photos?: UserProfilePhoto[];
    own_tags?: OwnTagPublic[];
}

export interface AiOnboardingMatchFeedbackEntry {
    candidate_id: number;
    liked: boolean;
    reason?: string;
}

export interface AiOnboardingMatchPreview {
    estimate: number | null;
    candidates: AiOnboardingMatchCandidate[];
    feedback: {
        current_index: number;
        total: number;
        completed: boolean;
        no_candidates?: boolean;
        entries: AiOnboardingMatchFeedbackEntry[];
    };
}

export interface AiOnboardingStatus {
    session_id: number | null;
    status: string | null;
    onboarding_completed: boolean;
    messages: AiOnboardingChatMessage[];
    missing_requirements: string[];
    conversation_phase?: string | null;
    pending_location?: AiOnboardingPendingLocation | null;
    nearby_match_estimate?: number | null;
    awaiting_location_confirmation?: boolean;
    quick_replies?: string[];
    appearance_selection?: AiOnboardingAppearanceSelection | null;
    looking_for_options?: AiOnboardingLookingForOptions | null;
    last_reply: string | null;
    pending_replies: string[];
    completed: boolean;
    photos: UserProfilePhoto[];
    self_text?: string | null;
    desired_text?: string | null;
    tags: {
        self: Tag[];
        desired: Tag[];
    };
    own_tags?: OwnTagPublic[];
    photo_step_active?: boolean;
    photo_skippable?: boolean;
    photo_skipped?: boolean;
    session_kind?: 'initial' | 'tag_restart';
    tag_restart_available?: boolean;
    profile_text_synthesis_pending?: boolean;
    match_preview?: AiOnboardingMatchPreview | null;
    ai_provider?: string | null;
    /** Non-production only: catalog/Nominatim lookup trace for the last location turn. */
    geocoding_debug?: Array<Record<string, unknown>> | null;
}

export type PublicProfileContext =
    | 'Discovery'
    | 'Chat'
    | 'DirectRequest'
    | 'RandomReveal'
    | 'DirectChat'
    | 'OnboardingMatchPreview'
    | 'AiMatchList'
    | 'AiMatchUnlocked'
    | 'MemberSearch'
    | 'LikeReceived'
    | 'LikeUnlocked'
    | 'ProfileViewReceived'
    | 'ProfileViewUnlocked';

export interface AiMatchProfileMeta {
    rank: number;
    match_score: number;
    photo_visible: boolean;
    unlocked: boolean;
    active_chat_backfill?: boolean;
}

export interface AiMatchListMeta {
    period_id: string;
    expires_at: string;
    refresh_in_seconds: number;
    list_size: number;
    unlock_profile_coins?: number;
    first_period_free: boolean;
}

export interface AiMatchListAccepted {
    period_id: string;
    expires_at: string;
    status: 'generating';
    poll_after_ms: number;
}

export interface AiMatchListItem extends PublicProfile {
    photos?: { id: number; url: string; is_primary: boolean }[];
    ai_match?: AiMatchProfileMeta;
}

export interface AiMatchList {
    period_id: string;
    expires_at: string;
    unlock_profile_coins?: number;
    first_period_free: boolean;
    items: AiMatchListItem[];
}

export interface AiMatchUnlockResult {
    profile: AiMatchListItem;
    balance?: number;
}
export type ChatRequestStatus =
    | 'Pending'
    | 'Waiting'
    | 'Accepted'
    | 'Rejected'
    | 'Cancelled'
    | 'Expired';
export type ChatRequestRole = 'sender' | 'recipient';
export type BlockScope = 'Global' | 'AnonymousLink';
export type ReferralInviteStatus = 'Invited' | 'Qualified' | 'Rewarded';
export type AnonymousSenderType = 'Member' | 'Guest';
export type NotificationDeliveryMode = 'ActivePlatformOnly' | 'AllPlatforms';
export type MemberEventType =
    | 'MatchFound'
    | 'ChatMessageReceived'
    | 'ChatEnded'
    | 'ChatRequestReceived'
    | 'ChatRequestUpdated'
    | 'LikedYou'
    | 'LikesMatched'
    | 'ProfileViewed'
    | 'AnonymousMessageReceived'
    | 'WalletBalanceChanged'
    | 'DiscoveryListRefreshed'
    | 'ProfileRevealed'
    | 'ReferralQualified'
    | 'ReferralMilestoneReached'
    | 'AiMatchDailyReady'
    | 'OnboardingIncompleteReminder'
    | 'GameStarted'
    | 'GameEnded'
    | 'TruthOrDareMatchFound'
    | 'SupportUserMessageReceived'
    | 'SupportAgentActivity'
    | 'PaymentInitiated'
    | 'PaymentCompleted';

export type TruthOrDareMode = 'with_moderator' | 'users_ask_each_other';
export type ChatGamePhase =
    | 'pick_player'
    | 'pick_category'
    | 'question_shown'
    | 'awaiting_continue'
    | 'pick_roles'
    | 'asker_turn'
    | 'discussion'
    | 'answering'
    | 'between_rounds'
    | 'ended';
export type ChatGameSessionStatus = 'active' | 'ended';
export type TruthOrDareGameAction =
    | 'choose_category'
    | 'reshuffle'
    | 'answered'
    | 'continue'
    | 'end_game'
    | 'ai_ask';
export type QuizBattleGameAction =
    | 'pick_category'
    | 'reroll_categories'
    | 'answer'
    | 'reveal_answer'
    | 'remove_two'
    | 'feedback';
export type QuizBattleFeedbackVote = 'cool' | 'disliked' | 'wrong_answer';
export type TruthOrDareCategoryCode = 'truth' | 'truth_adult' | 'dare' | 'dare_adult';
export type TruthOrDareMatchState = 'none' | 'searching' | 'matched';

export interface QuizBattlePlayerCard {
    id: number;
    display_name: string | null;
    avatar_url: string | null;
}

export interface ChatGameSession {
    id: number;
    chat_session_id: number;
    game_type: string;
    mode: string;
    status: ChatGameSessionStatus;
    phase: ChatGamePhase;
    state: Record<string, unknown>;
    started_by_id: number;
    started_at: string | null;
    ended_at: string | null;
    active_user_id?: number | null;
    asker_id?: number | null;
    answerer_id?: number | null;
    category_code?: string | null;
    question_id?: number | null;
    allowed_actions: string[];
    pinned_summary: string | null;
    product_line?: ChatProductLine;
    stops_chat_on_end?: boolean;
    member_one_id?: number;
    member_two_id?: number;
    current_round?: number;
    total_rounds?: number;
    picker_user_id?: number | null;
    your_total_score?: number;
    opponent_total_score?: number | null;
    outcome_for_viewer?: 'win' | 'lose' | 'draw' | null;
    you?: QuizBattlePlayerCard | null;
    opponent?: QuizBattlePlayerCard | null;
}

export interface QuizBattleMatchStatus {
    status: 'none' | 'searching' | 'matched';
    opponent_gender?: Gender | null;
    joined_at?: string | null;
    session_id?: number | null;
    game_session_id?: number | null;
    partner_user_id?: number | null;
}

export interface TruthOrDareCategory {
    id: number;
    code: TruthOrDareCategoryCode;
    name_en: string;
    name_fa: string;
    sort_order: number;
    is_active: boolean;
}

export interface GamesCatalogGameMode {
    id: TruthOrDareMode;
    name_key: string;
}

export interface GamesCatalogGame {
    id: string;
    name_key: string;
    description_key: string;
    image_url: string;
    modes: GamesCatalogGameMode[];
    start_coins?: number;
    queue_join_coins?: number | null;
    winner_reward_coins?: number;
}

export interface GamesCatalog {
    games: GamesCatalogGame[];
}

export interface TruthOrDareMatchStatus {
    state: TruthOrDareMatchState;
    mode?: TruthOrDareMode | null;
    session_id?: number | null;
    partner_user_id?: number | null;
    joined_at?: string | null;
}

export interface ChatMessageGameMetadata {
    game_session_id?: number;
    event?: string;
    game_type?: string;
    body_en?: string;
    body_fa?: string;
    category_code?: string;
    actor_user_id?: number;
    asker_id?: number;
    answerer_id?: number;
    question_id?: number;
    ai_generated?: boolean;
    mode?: string;
    [key: string]: unknown;
}

export interface PublicProfile {
    id: number;
    display_name: string | null;
    gender: Gender | null;
    looking_for?: LookingFor | null;
    age: number | null;
    height: number | null;
    more_info?: UserMoreInfo | null;
    province: string | null;
    city: string | null;
    bio: string | null;
    self_text?: string | null;
    desired_text?: string | null;
    avatar_url: string | null;
    own_tags?: OwnTagPublic[];
    verification_status: VerificationStatus;
    context: PublicProfileContext;
    has_chat: boolean;
    chat_session_id: number | null;
    presence?: PartnerPresence | null;
    /** Whether the authenticated viewer already liked this member. */
    liked: boolean;
    ai_match?: AiMatchProfileMeta;
    like?: {
        like_id: number;
        unlocked: boolean;
        matched: boolean;
        created_at: string | null;
    };
    profile_view?: {
        profile_view_id: number;
        unlocked: boolean;
        created_at: string | null;
        last_viewed_at: string | null;
    };
}

export interface LikesMeta {
    send_coins?: number;
    unlock_coins?: number;
    received_visible_count: number;
    received_locked_count: number;
}

export interface LikeReceivedItem {
    like_id: number;
    unlocked: boolean;
    matched: boolean;
    created_at: string | null;
    unlocked_at: string | null;
    chat_session_id: number | null;
    has_direct_chat: boolean;
    context: PublicProfileContext;
    profile: PublicProfile;
}

export interface LikesReceivedResponse {
    items: LikeReceivedItem[];
    unlock_coins?: number;
    send_coins?: number;
}

export interface LikeResult {
    like_id: number;
    liked_user_id: number;
    matched: boolean;
    chat_session_id: number | null;
    /** True when mutual match reused an existing DirectChat session. */
    already_chatting: boolean;
    balance?: number;
}

export interface LikeUnlockResult {
    item: LikeReceivedItem;
    balance?: number;
}

export interface ProfileViewMeta {
    unlock_coins?: number;
    received_visible_count: number;
    received_locked_count: number;
}

export interface ProfileViewReceivedItem {
    profile_view_id: number;
    unlocked: boolean;
    created_at: string | null;
    last_viewed_at: string | null;
    unlocked_at: string | null;
    chat_session_id: number | null;
    has_direct_chat: boolean;
    context: PublicProfileContext;
    profile: PublicProfile;
}

export interface ProfileViewReceivedResponse {
    items: ProfileViewReceivedItem[];
    unlock_coins?: number;
}

export interface ProfileViewRecordResult {
    profile_view_id: number;
    viewed_user_id: number;
    created: boolean;
    last_viewed_at: string | null;
}

export interface ProfileViewUnlockResult {
    item: ProfileViewReceivedItem;
    balance?: number;
}

export interface VerificationStatusResponse {
    status: VerificationStatus;
    badge: 'verified' | null;
    rejected_at: string | null;
}

export interface VerificationSubmitRequest {
    national_id: string;
    birth_date: string;
}

export interface ChatRequest {
    id: number;
    status: ChatRequestStatus;
    session_status: ChatSessionStatus;
    chat_session_id: number | null;
    initiator_id: number;
    recipient_id: number;
    expires_at: string | null;
    created_at: string | null;
    role: ChatRequestRole;
}

export interface ChatRequestsPendingLimits {
    max_outgoing_pending: number;
    outgoing_pending_count: number;
    can_send: boolean;
}

export interface ChatRequestsPendingResponse {
    incoming: ChatRequest[];
    outgoing: ChatRequest[];
    limits: ChatRequestsPendingLimits;
}

export interface BlockedMember {
    user_id: number;
    display_name: string | null;
    scope: BlockScope;
    blocked_at: string | null;
}

export interface BlockMemberRequest {
    blocked_user_id: number;
    scope?: BlockScope;
}

export interface DiscoveryReportRequest {
    reported_user_id: number;
    reason?: string | null;
}

export interface ReferralCode {
    referral_code: string;
    share_urls: Partial<Record<'Web' | 'Telegram' | 'Bale' | 'Rubika', string>>;
    share_url: string | null;
    referral_status: ReferralInviteStatus | null;
}

export interface ReferralInvite {
    user_id: number;
    display_name: string | null;
    status: ReferralInviteStatus | null;
    invited_at: string | null;
    qualified_at: string | null;
    rewarded_at: string | null;
}

export interface ReferralMilestoneSummaryItem {
    milestone_key: 'pro' | 'plus' | 'ultra';
    threshold: number;
    plan_code: string;
    duration: string;
    claimed: boolean;
    granted: boolean;
    claimed_at: string | null;
}

export interface ReferralNextMilestone {
    milestone_key: 'pro' | 'plus' | 'ultra';
    plan_code: string;
    threshold: number;
    remaining: number;
}

export interface ReferralRewardsSummary {
    qualified_count: number;
    program_started_at: string | null;
    milestones: ReferralMilestoneSummaryItem[];
    next_milestone: ReferralNextMilestone | null;
}

export interface ApplyReferralRequest {
    referral_code: string;
}

export interface AnonymousLinkMyLink {
    slug: string;
    url: string;
}

export interface AnonymousLinkTarget {
    slug: string;
    display_hint: string;
}

export interface AnonymousLinkSession {
    id: number;
    anonymous_alias: string | null;
    last_message_at: string | null;
    sender_type: AnonymousSenderType;
    messages?: AnonymousLinkMessage[];
}

export interface AnonymousLinkMessage {
    id: number;
    session_id: number;
    sender_id?: number | null;
    content_type: MessageContentType;
    body: string | null;
    media_ref: string | null;
    anonymous_alias: string | null;
    seen_at: string | null;
    liked_at: string | null;
    created_at: string | null;
}

export interface AnonymousLinkSendResult {
    session: AnonymousLinkSession;
    message: AnonymousLinkMessage;
    guest_sender_token: string | null;
}

export interface AnonymousBlock {
    sender_key: string;
    blocked_at: string | null;
}

export interface MemberNotification {
    id: number;
    event_type: MemberEventType;
    payload: Record<string, unknown>;
    read_at: string | null;
    created_at: string | null;
}

export interface NotificationPreferences {
    delivery_mode: NotificationDeliveryMode;
    events: Record<MemberEventType, boolean>;
    online_status_visibility?: OnlineStatusVisibility;
}

export interface MemberSettings {
    preferences: NotificationPreferences;
}
