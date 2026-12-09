import type { ScreenName } from '@/platform/api/types';
import type { BottomTab } from '@/features/stranger/helpers';
import { routes } from '@/platform/api/endpoints';

/**
 * Canonical Mini App page paths (under `/miniapp/…`).
 * Source of truth for path strings: `routes` in endpoints.ts.
 */
export const pagePaths = {
    discover: routes.discover,
    match: routes.match,
    likes: routes.likes,
    sparkles: routes.sparkles,
    search: '/miniapp/search',
    profile: routes.profile,

    profileView: routes.profileView,
    profileEdit: routes.profileEdit,
    ownTags: routes.ownTags,
    desiredTags: routes.desiredTags,
    blocked: routes.blocked,
    wallet: routes.wallet, // legacy → plans
    plans: routes.plans,
    paymentResult: routes.paymentResult,
    referral: routes.referral,
    settings: routes.settings,
    faq: routes.faq,
    privacy: routes.privacy,
    deleteAccount: routes.deleteAccount,
    boost: routes.boost,

    chatInbox: routes.chatInbox,
    chatThread: routes.chatThread,
    supportChat: routes.supportChat,
    onboarding: routes.aiOnboarding,
    kycVerify: routes.kycVerify,
    blueTickInfo: routes.blueTickInfo,
    strangerChat: routes.strangerChat,
    devChatSimulator: routes.devChatSimulator,
} as const;

/** Screens that live inside StrangerChatPage (not standalone router pages). */
const SCREEN_PATHS: Partial<Record<ScreenName, string>> = {
    users: pagePaths.discover,
    profile: pagePaths.profileView,
    edit: pagePaths.profileEdit,
    'own-tags': pagePaths.ownTags,
    'desired-tags': pagePaths.desiredTags,
    blocked: pagePaths.blocked,
    likes: pagePaths.likes,
    plans: pagePaths.plans,
    'payment-result': pagePaths.paymentResult,
    referral: pagePaths.referral,
    settings: pagePaths.settings,
    faq: pagePaths.faq,
    privacy: pagePaths.privacy,
    'delete-account': pagePaths.deleteAccount,
    boost: pagePaths.boost,
};

const TAB_PATHS: Record<BottomTab, string> = {
    discover: pagePaths.discover,
    'tag-pair-match': pagePaths.match,
    likes: pagePaths.likes,
    sparkles: pagePaths.sparkles,
    profile: pagePaths.profile,
    chat: pagePaths.chatInbox,
};

/** Paths that render StrangerChatPage (shell), excluding standalone chat/onboarding/etc. */
const SHELL_PATHS = new Set<string>([
    routes.strangerChat,
    pagePaths.discover,
    pagePaths.match,
    pagePaths.likes,
    pagePaths.sparkles,
    pagePaths.search,
    pagePaths.profile,
    pagePaths.profileView,
    pagePaths.profileEdit,
    pagePaths.ownTags,
    pagePaths.desiredTags,
    pagePaths.blocked,
    pagePaths.wallet,
    pagePaths.plans,
    pagePaths.paymentResult,
    pagePaths.referral,
    pagePaths.settings,
    pagePaths.faq,
    pagePaths.privacy,
    pagePaths.deleteAccount,
    pagePaths.boost,
]);

export type ResolvedShellRoute =
    | { kind: 'tab'; tab: BottomTab; screen: 'users' }
    | { kind: 'screen'; screen: ScreenName; tab?: BottomTab };

export function pathForScreen(screen: ScreenName, tab: BottomTab = 'discover'): string {
    if (screen === 'users' || screen === 'loading') {
        return pathForTab(tab);
    }
    return SCREEN_PATHS[screen] ?? pathForTab(tab);
}

export function pathForTab(tab: BottomTab): string {
    return TAB_PATHS[tab] ?? pagePaths.discover;
}

export function isShellPath(pathname: string): boolean {
    const path = pathname.replace(/\/+$/, '') || '/';
    if (SHELL_PATHS.has(path)) {
        return true;
    }
    // Legacy Telegram deep-link segments: /miniapp/stranger-chat/wallet
    if (path.startsWith(`${routes.strangerChat}/`)) {
        return true;
    }
    return false;
}

/**
 * Map a pathname to shell screen/tab. Returns null for standalone pages (chat, onboarding, …).
 */
export function resolveShellPath(pathname: string): ResolvedShellRoute | null {
    const path = pathname.replace(/\/+$/, '') || '/';

    if (path === routes.strangerChat || path === pagePaths.discover) {
        return { kind: 'tab', tab: 'discover', screen: 'users' };
    }
    if (path === pagePaths.match) {
        return { kind: 'tab', tab: 'tag-pair-match', screen: 'users' };
    }
    if (path === pagePaths.likes) {
        return { kind: 'tab', tab: 'likes', screen: 'users' };
    }
    if (path === pagePaths.sparkles) {
        return { kind: 'tab', tab: 'sparkles', screen: 'users' };
    }
    if (path === pagePaths.search) {
        return { kind: 'tab', tab: 'discover', screen: 'users' };
    }
    if (path === pagePaths.profile) {
        return { kind: 'tab', tab: 'profile', screen: 'users' };
    }

    if (path === pagePaths.profileView) {
        return { kind: 'screen', screen: 'profile' };
    }
    if (path === pagePaths.profileEdit) {
        return { kind: 'screen', screen: 'edit' };
    }
    if (path === pagePaths.ownTags) {
        return { kind: 'screen', screen: 'own-tags' };
    }
    if (path === pagePaths.desiredTags) {
        return { kind: 'screen', screen: 'desired-tags' };
    }
    if (path === pagePaths.blocked) {
        return { kind: 'screen', screen: 'blocked' };
    }
    if (path === pagePaths.wallet) {
        return { kind: 'screen', screen: 'plans' };
    }
    if (path === pagePaths.plans) {
        return { kind: 'screen', screen: 'plans' };
    }
    if (path === pagePaths.paymentResult) {
        return { kind: 'screen', screen: 'payment-result' };
    }
    if (path === pagePaths.referral) {
        return { kind: 'screen', screen: 'referral' };
    }
    if (path === pagePaths.settings) {
        return { kind: 'screen', screen: 'settings' };
    }
    if (path === pagePaths.faq) {
        return { kind: 'screen', screen: 'faq' };
    }
    if (path === pagePaths.privacy) {
        return { kind: 'screen', screen: 'privacy' };
    }
    if (path === pagePaths.deleteAccount) {
        return { kind: 'screen', screen: 'delete-account' };
    }
    if (path === pagePaths.boost) {
        return { kind: 'screen', screen: 'boost' };
    }

    // Legacy: /miniapp/stranger-chat/<segment> (Telegram start_param style)
    if (path.startsWith(`${routes.strangerChat}/`)) {
        const segment = decodeURIComponent(path.slice(routes.strangerChat.length + 1));
        return resolveLegacyStartSegment(segment);
    }

    return null;
}

function resolveLegacyStartSegment(segment: string): ResolvedShellRoute | null {
    if (
        !segment
        || segment.startsWith('chat-')
        || segment.startsWith('profile-')
        || segment.startsWith('request-')
        || segment.startsWith('ref_')
    ) {
        // Handled by bootstrap startParam — stay on discover shell.
        return { kind: 'tab', tab: 'discover', screen: 'users' };
    }
    if (segment === 'likes' || segment === 'requests' || segment === 'views' || segment === 'profile-views') {
        return { kind: 'tab', tab: 'likes', screen: 'users' };
    }
    if (segment === 'sparkles') {
        return { kind: 'tab', tab: 'sparkles', screen: 'users' };
    }
    if (segment === 'edit') {
        return { kind: 'screen', screen: 'edit' };
    }
    if (segment === 'wallet' || segment === 'plans') {
        return { kind: 'screen', screen: 'plans' };
    }
    if (segment === 'referral') {
        return { kind: 'screen', screen: 'referral' };
    }
    if (segment === 'random') {
        return { kind: 'tab', tab: 'discover', screen: 'users' };
    }

    const asScreen = segment as ScreenName;
    if (SCREEN_PATHS[asScreen]) {
        return { kind: 'screen', screen: asScreen };
    }

    return { kind: 'tab', tab: 'discover', screen: 'users' };
}

/** Flat list of shell Route paths for AppRoot (no :params). */
export const shellRoutePaths: string[] = [
    routes.strangerChat,
    pagePaths.discover,
    pagePaths.match,
    pagePaths.likes,
    pagePaths.sparkles,
    pagePaths.search,
    pagePaths.profile,
    pagePaths.profileView,
    pagePaths.profileEdit,
    pagePaths.ownTags,
    pagePaths.desiredTags,
    pagePaths.blocked,
    pagePaths.wallet,
    pagePaths.plans,
    pagePaths.paymentResult,
    pagePaths.referral,
    pagePaths.settings,
    pagePaths.faq,
    pagePaths.privacy,
    pagePaths.deleteAccount,
    pagePaths.boost,
];
