import type { BottomTab } from '@/features/stranger/helpers';
import type { ScreenName } from '@/platform/api/types';
import type { TelegramWebApp } from '@/platform/telegram/types';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';

/** Page shell colors from the brutalism redesign. */
export const BRUTAL_PAGE_BG = {
    discover: '#E1F8A6',
    'tag-pair-match': '#F7A8A8',
    profile: '#FFB7EB',
    sparkles: '#F7A8A8',
    chat: '#D1D7FF',
    likes: '#FFC4D6',
} as const satisfies Record<BottomTab, string>;

/** Standalone routes outside the stranger bottom-tab shell. */
export const BRUTAL_ROUTE_BG = {
    inbox: '#D1D7FF',
    thread: '#F0EEFF',
    onboarding: '#E8E8FF',
} as const;

/** Shared brand accent used on CTAs across brutal pages. */
export const BRUTAL_ACCENT = '#E1F8A6';
export const BRUTAL_ACCENT_INK = '#111111';
export const BRUTAL_SUCCESS = '#3DDC84';

function shellColorForTab(tab: BottomTab): string {
    return BRUTAL_PAGE_BG[tab] ?? BRUTAL_PAGE_BG.discover;
}

/**
 * Resolve the chrome / body color for the current stranger shell state.
 * Sub-screens keep the color of the active bottom tab (usually profile).
 */
export function resolveBrutalShellColor(
    activeBottomTab: BottomTab,
    currentScreen: ScreenName,
): string {
    if (currentScreen === 'loading') {
        return BRUTAL_PAGE_BG.discover;
    }
    // Edit profile (+ own-tags wizard) shares the pink profile palette.
    if (currentScreen === 'edit' || currentScreen === 'own-tags') {
        return '#FDBBFF';
    }
    if (currentScreen === 'desired-tags') {
        return '#B8F0E8';
    }
    if (currentScreen === 'plans') {
        return '#FFC5F3';
    }
    if (currentScreen === 'payment-result') {
        return '#D4F5E8';
    }
    if (currentScreen === 'referral') {
        return '#C5CEF9';
    }
    if (currentScreen === 'boost') {
        return '#DFF58A';
    }
    if (currentScreen === 'settings') {
        return '#FFB6F1';
    }
    if (currentScreen === 'delete-account') {
        return '#EDE6F8';
    }
    if (currentScreen === 'likes') {
        return '#FFC4D6';
    }
    // Viewing a member profile (from discovery / chat / likes).
    if (currentScreen === 'profile') {
        return '#E8E8FF';
    }
    if (currentScreen === 'faq') {
        return '#B8F0D4';
    }
    if (currentScreen === 'privacy' || currentScreen === 'blocked') {
        return BRUTAL_PAGE_BG.profile;
    }
    return shellColorForTab(activeBottomTab);
}

/**
 * Paint Telegram chrome + document background to match the active brutal page.
 * Also nudges brand tokens (--primary / contrast) toward the lime CTA palette.
 */
export function applyBrutalShellChrome(
    color: string,
    webApp: TelegramWebApp = resolveTelegramWebApp(),
): void {
    const root = document.documentElement;

    root.style.backgroundColor = color;
    document.body.style.backgroundColor = color;
    root.style.setProperty('--brutal-shell-bg', color);
    root.style.setProperty('--base-bg', color);
    root.style.setProperty('--app-header', color);
    root.style.setProperty('--bottom-bar-bg', color);
    root.style.setProperty('--section-separator', color);

    // Brand accent = lime CTA used across For You / Match / Profile
    root.style.setProperty('--primary', BRUTAL_ACCENT);
    root.style.setProperty('--primary-light', '#7CB518');
    root.style.setProperty('--primary-dark', '#9BCF2E');
    root.style.setProperty('--primary-contrast', BRUTAL_ACCENT_INK);
    root.style.setProperty('--primary-soft', 'color-mix(in srgb, #E1F8A6 35%, transparent)');
    root.style.setProperty('--primary-border', 'color-mix(in srgb, #111 35%, transparent)');
    root.style.setProperty('--primary-glow', 'color-mix(in srgb, #E1F8A6 40%, transparent)');
    root.style.setProperty('--base-accent', BRUTAL_ACCENT);
    root.style.setProperty('--base-accent-light', '#7CB518');
    root.style.setProperty('--button-text', BRUTAL_ACCENT_INK);
    root.style.setProperty('--success', BRUTAL_SUCCESS);
    root.style.setProperty('--base-text', BRUTAL_ACCENT_INK);
    root.style.setProperty('--base-muted', '#444444');
    root.style.setProperty('--base-subtle', '#555555');
    root.style.setProperty('--base-surface', '#ffffff');
    root.style.setProperty('--base-surface-2', '#ffffff');
    root.style.setProperty('--hairline', 'color-mix(in srgb, #111 14%, transparent)');
    root.style.setProperty('--hairline-strong', 'color-mix(in srgb, #111 22%, transparent)');

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', color);
    }

    try {
        webApp.setHeaderColor?.(color);
        webApp.setBackgroundColor?.(color);
        webApp.setBottomBarColor?.(color);
    } catch {
        // Older clients may reject arbitrary hex.
    }
}
