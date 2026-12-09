// Chat domain types — mirror Nahsenas core shapes so the ported UI consumes
// backend responses (proxied through /api/miniapp/chat) without remapping.

export type MessageContentType = 'Text' | 'Media' | 'System';
export type MediaKind = 'Image' | 'Voice' | 'Video' | 'Document';
export type MediaViewMode = 'Normal' | 'TimedCountdown' | 'ViewOnce';
export type MediaState = 'available' | 'locked' | 'open' | 'expired';
export type ChatProductLine = 'AnonymousLink' | 'RandomMatch' | 'DirectRequest' | 'DirectChat';
export type ChatSessionStatus = 'Searching' | 'Active' | 'Ended';
export type ProfileVisibility = 'Anonymous' | 'Revealed';
export type MessageReadState = 'sent' | 'read';
export type SendState = 'pending' | 'sent' | 'failed';

export const REACTION_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '😡', '🔥', '👏'] as const;
export type ReactionEmoji = (typeof REACTION_EMOJIS)[number];

export interface ChatReactionGroup {
    emoji: string;
    count: number;
    reacted?: boolean;
}

export interface ChatMessageReplyRef {
    id: number;
    sender_id: number;
    content_type: MessageContentType;
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
}

export interface ChatMessage {
    /** Null/0 until `.ChatMessagePersisted` binds a server id (contract 2.13). */
    id: number | null;
    session_id: number;
    sender_id: number;
    content_type: MessageContentType;
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
    media_url?: string | null;
    thumbnail_ref?: string | null;
    thumbnail_url?: string | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
    media_state?: MediaState | null;
    system_event?: string | null;
    metadata?: {
        body_fa?: string | null;
        body_en?: string | null;
        [key: string]: unknown;
    } | null;
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    reply_to?: ChatMessageReplyRef | null;
    reactions?: ChatReactionGroup[];
    read_state?: MessageReadState; // present on own messages
    is_read?: boolean; // present on partner messages
    created_at: string;
    /** Core 3.10.0 — ISO8601 when the body/caption was last edited. */
    edited_at?: string | null;
    /** Core 3.10.0 — true when edited_at is set. */
    is_edited?: boolean;

    // client-only fields (never sent by core)
    client_message_id?: string;
    _local?: boolean;
    _sendState?: SendState;
}

/** REST 202 Accepted body for send endpoints (BFF / non-WS callers). */
export interface ChatMessageAccepted {
    client_message_id: string;
    session_id: number;
    status: 'accepted';
}

export type OnlineStatusVisibility = 'Everybody' | 'Nobody';

/** Core v3.4.0 uses Recently|WeekAgo|LongAgo; older chat payloads may use snake_case. */
export type LastSeenBucket =
    | 'Recently'
    | 'WeekAgo'
    | 'LongAgo'
    | 'just_now'
    | 'today'
    | 'yesterday'
    | 'this_week'
    | 'this_month'
    | 'long_ago'
    | null;

export interface PartnerPresence {
    visibility?: OnlineStatusVisibility;
    is_online?: boolean;
    last_seen_at?: string | null;
    last_seen_bucket?: LastSeenBucket;
    online_expires_at?: string | null;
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
    reply_to?: ChatMessageReplyRef | null;
    created_at?: string | null;
    edited_at?: string | null;
    is_edited?: boolean;
}

/** Live push when a message is soft-deleted for everyone (contract 2.23.0). */
export interface ChatMessageDeletedPayload {
    session_id: number;
    message_id: number | null;
    client_message_id: string | null;
    deleted_by_user_id: number;
    deleted_at: string;
}

/** Soft-delete chat from inbox (contract 5.1.0) — user channel. */
export interface ChatSessionDeletedPayload {
    session_id: number;
    for_both: boolean;
    deleted_by_user_id: number;
    deleted_at: string;
    history_cleared_before_message_id?: number | null;
}

export interface ChatMessageDeletionRow {
    message_id: number | null;
    client_message_id: string | null;
    deleted_at_ms: number;
}

/** Redis missed-edit sync row (contract 3.10.0). */
export interface ChatMessageEditRow {
    message_id: number | null;
    client_message_id: string | null;
    body: string;
    edited_at_ms: number;
}

export interface TypingUpdatedPayload {
    session_id: number;
    user_id: number;
    is_typing: boolean;
}

export interface UserPresenceUpdatedPayload {
    user_id: number;
    presence: PartnerPresence;
}

export interface ChatPartner {
    id?: number | null;
    display_name?: string | null;
    avatar_url?: string | null;
    gender?: string | null;
    visibility?: ProfileVisibility;
    is_verified?: boolean;
    presence?: PartnerPresence;
    account_status?: string;
}

export interface ChatBlockStatus {
    is_blocked_by_me?: boolean;
    is_blocked_by_them?: boolean;
}

/** Contract 5.21.0 — viewer-relative DirectChat acceptance gate flags. */
export interface DirectChatGate {
    status: 'pending' | 'accepted' | 'rejected';
    initiator_id?: number | null;
    viewer_is_initiator: boolean;
    can_compose: boolean;
    show_resend_cta: boolean;
    show_accept_prompt: boolean;
}

export interface ChatSession {
    id: number;
    product_line?: ChatProductLine;
    status?: ChatSessionStatus;
    partner?: ChatPartner;
    is_blocked?: boolean;
    block_status?: ChatBlockStatus;
    matched_via_like?: boolean;
    /** Contract 5.11.0 — permanently unmatched DirectChat. */
    unmatched?: boolean;
    unmatched_at?: string | null;
    /** Contract 5.19.1 — when session status is Ended. */
    ended_at?: string | null;
    /** Contract 5.21.0 — present on DirectChat sessions; null for other lines. */
    direct_chat_gate?: DirectChatGate | null;
}

export interface ChatInboxItem {
    session_id: number;
    product_line?: ChatProductLine;
    /** Contract 5.19.1 — authoritative chat_sessions.status (do not infer from is_active). */
    status?: ChatSessionStatus;
    ended_at?: string | null;
    last_message_id?: number | null;
    history_cleared_before_message_id?: number | null;
    last_message_preview?: string | null;
    last_message_at?: string | null;
    partner?: ChatPartner;
    /** Legacy inbox denorm — NOT session Active/Ended. Do not use for freeze. */
    is_active?: boolean;
    is_pinned?: boolean;
    pinned_at?: string | null;
    is_muted?: boolean;
    muted_at?: string | null;
    unread_count?: number;
    last_message_is_mine?: boolean;
    last_message_read_state?: MessageReadState;
    last_message_reactions_summary?: ChatReactionGroup[];
    matched_via_like?: boolean;
    /** Contract 5.11.0 — permanently unmatched DirectChat. */
    unmatched?: boolean;
    unmatched_at?: string | null;
}

export interface ChatMediaUploadResponse {
    media_ref: string;
    media_kind: MediaKind;
    mime_type: string;
    size_bytes: number;
    media_url: string;
    thumbnail_ref?: string | null;
    thumbnail_url?: string | null;
}

export interface ChatMediaUrlEntry {
    media_url?: string | null;
    thumbnail_url?: string | null;
}

export interface RealtimeConfig {
    broadcaster: 'reverb';
    key: string;
    host: string;
    port: number;
    scheme: string;
    auth_endpoint: string;
    user_channel: string;
    session_channel_prefix?: string;
    events?: string[];
    client_commands?: string[];
    contract_version?: string;
    realtime_payload_version?: number;
}

export interface RealtimeTokenResponse {
    token: string | null;
    token_type?: string;
    expires_at: string | null;
    contract_version?: string;
    realtime_payload_version?: number;
    realtime: RealtimeConfig | null;
}

export interface PaginatedMessages {
    data: ChatMessage[];
    meta?: { current_page?: number; last_page?: number; per_page?: number; total?: number };
}

export type RealtimeConnectionState = 'disconnected' | 'connecting' | 'reconnecting' | 'connected';
