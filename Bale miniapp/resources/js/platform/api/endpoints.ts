import { VITE } from '@/platform/viteEnv';

export const AUTH_URL = '/api/auth/bale';

/** Browser-facing Core origin (no trailing slash). APIs live under `{CORE_BASE}/api`. */
export const CORE_BASE_URL = VITE.coreBaseUrl;
export const CORE_API = `${CORE_BASE_URL}/api`;

/** Telegram platform same-origin APIs (auth, presence, tg photos, support contact, ack). */
export const PLATFORM_API = '/api';

export const STRANGER_API = CORE_API;
export const CHAT_API = `${CORE_API}/chat`;
export const SUPPORT_CONTACT_URL = `${PLATFORM_API}/miniapp/stranger/support/contact`;
export const RANDOM_SEARCH_ACK_URL = `${PLATFORM_API}/miniapp/stranger/profile/random-search-incomplete-ack`;
export const REFERRAL_PREPARE_SHARE_URL = `${PLATFORM_API}/miniapp/stranger/referral/prepare-share`;
export const CHAT_PRESENCE_API = `${PLATFORM_API}/miniapp/chat`;
/** Platform: send /start-like welcome so the bot stays high in the chat list. */
export const SESSION_OPEN_URL = `${PLATFORM_API}/miniapp/session-open`;
/** Same-origin relay to Core GET /api/realtime/config (avoids flaky browser→Core). */
export const REALTIME_CONFIG_URL = `${PLATFORM_API}/miniapp/realtime/config`;
/** Same-origin relay to Core POST /api/broadcasting/auth. */
export const BROADCASTING_AUTH_URL = `${PLATFORM_API}/miniapp/broadcasting/auth`;
export const AI_ONBOARDING_API = `${CORE_API}/ai-onboarding`;
export const AI_ONBOARDING_PLATFORM_API = `${PLATFORM_API}/miniapp/onboarding`;
export const AI_MATCH_API = `${CORE_API}/ai-match`;
export const TAG_PAIR_MATCH_API = `${CORE_API}/tag-pair-match`;
export const LOCATION_PROVINCES = `${CORE_API}/location/provinces`;
export const LOCATION_CITIES = `${CORE_API}/location/cities`;
export const DEV_BOT_PREVIEW = '/api/dev/bot-preview';
export const DEV_CHAT = '/api/dev/chat';
export const DEV_ACCOUNT_SWITCH_URL = '/api/dev/account-switch';

export const TOKEN_KEY = 'nahsenas_api_token';
export const TOKEN_USER_KEY = 'nahsenas_api_token_user_id';

/** Core integration contract — keep aligned with config/nahsenas.php default. */
export const NAHSENAS_CONTRACT_VERSION = '8.0.0';

/**
 * App page URLs (SPA under Laravel `/miniapp/{any?}` catch-all).
 * Shell tabs/screens also listed in `pageRoutes.ts` — keep names aligned.
 */
export const routes = {
    // Home / legacy Telegram entry
    strangerChat: '/miniapp/stranger-chat',

    // Bottom tabs
    discover: '/miniapp/discover',
    match: '/miniapp/match',
    likes: '/miniapp/likes',
    sparkles: '/miniapp/sparkles',
    search: '/miniapp/search',
    profile: '/miniapp/profile',

    // Profile & account overlays
    profileView: '/miniapp/profile_view',
    profileEdit: '/miniapp/profile_edit',
    ownTags: '/miniapp/own_tags',
    desiredTags: '/miniapp/desired_tags',
    blocked: '/miniapp/blocked',
    settings: '/miniapp/settings',
    deleteAccount: '/miniapp/delete_account',

    // Wallet / growth
    wallet: '/miniapp/wallet',
    plans: '/miniapp/plans',
    paymentResult: '/miniapp/payment_result',
    referral: '/miniapp/referral',
    boost: '/miniapp/boost',

    // Legal
    faq: '/miniapp/faq',
    privacy: '/miniapp/privacy',

    // Chat & messaging
    chatInbox: '/miniapp/chat',
    chatThread: '/miniapp/chat/:sessionId',
    supportChat: '/miniapp/support/:sessionId',

    // Other standalone pages
    aiOnboarding: '/miniapp/onboarding',
    kycVerify: '/miniapp/kyc-verify',
    blueTickInfo: '/miniapp/blue-tick-info',
    devChatSimulator: '/dev/chat-simulator',
};

export const chatThreadPath = (sessionId: number | string): string => `/miniapp/chat/${sessionId}`;
export const supportChatPath = (sessionId: number | string): string => `/miniapp/support/${sessionId}`;
