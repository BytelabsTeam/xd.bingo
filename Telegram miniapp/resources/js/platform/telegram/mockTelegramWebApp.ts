import type {
    TelegramBackButton,
    TelegramLocationData,
    TelegramLocationManager,
    TelegramThemeParams,
    TelegramWebApp,
} from './types';

import { TOKEN_KEY, TOKEN_USER_KEY } from '@/platform/api/endpoints';
import { applyChatWallpaperCssVars } from '@/features/chat/lib/wallpaperPalette';

const DEV_USER_KEY = 'miniapp_dev_telegram_user_id';
const DEV_START_PARAM_KEY = 'miniapp_dev_start_param';
const DEV_NAME_KEY = 'miniapp_dev_telegram_name';
const DEFAULT_DEV_NAME = 'Mahi 🌻';

function createBackButton(): TelegramBackButton {
    let handler: (() => void) | null = null;

    return {
        isVisible: false,
        show() {
            this.isVisible = true;
        },
        hide() {
            this.isVisible = false;
        },
        onClick(callback: () => void) {
            handler = callback;
        },
        offClick(callback: () => void) {
            if (handler === callback) {
                handler = null;
            }
        },
        trigger() {
            handler?.();
        },
    } as TelegramBackButton & { trigger: () => void };
}

export function getDevTelegramUserId(): string {
    const cfg = window.__MINIAPP_CONFIG__;
    return sessionStorage.getItem(DEV_USER_KEY) || cfg?.devUserId || '123456789';
}

export function setDevTelegramUserId(id: string): void {
    const trimmed = id.trim();
    const previous = sessionStorage.getItem(DEV_USER_KEY);

    sessionStorage.setItem(DEV_USER_KEY, trimmed);

    if (previous && previous !== trimmed) {
        // Clear both durable + session mirrors without importing api/client (cycle).
        try {
            localStorage.removeItem(TOKEN_KEY);
            localStorage.removeItem(TOKEN_USER_KEY);
        } catch {
            // ignore
        }
        try {
            sessionStorage.removeItem(TOKEN_KEY);
            sessionStorage.removeItem(TOKEN_USER_KEY);
        } catch {
            // ignore
        }
        void import('@/platform/lib/sessionReset').then((m) => m.resetClientSessionState());
    }
}

/**
 * Mocked Telegram first/last name used in local dev mode, so the "use my Telegram
 * name" AI onboarding step (see TelegramNamePrompt) can be exercised without a
 * real Telegram client. Override via sessionStorage for manual testing, e.g.
 * `sessionStorage.setItem('miniapp_dev_telegram_name', 'Ali Rezaei')`.
 */
export function getDevTelegramName(): string {
    return sessionStorage.getItem(DEV_NAME_KEY) || DEFAULT_DEV_NAME;
}

export function setDevTelegramName(name: string): void {
    if (name.trim()) {
        sessionStorage.setItem(DEV_NAME_KEY, name.trim());
    } else {
        sessionStorage.removeItem(DEV_NAME_KEY);
    }
}

export function getDevStartParam(): string {
    return sessionStorage.getItem(DEV_START_PARAM_KEY) || '';
}

export function setDevStartParam(param: string): void {
    if (param) {
        sessionStorage.setItem(DEV_START_PARAM_KEY, param);
    } else {
        sessionStorage.removeItem(DEV_START_PARAM_KEY);
    }
}

function createMockLocationManager(): TelegramLocationManager {
    let isInited = false;
    let isAccessRequested = false;
    let isAccessGranted = false;

    const mockLocation: TelegramLocationData = {
        latitude: 35.6892,
        longitude: 51.389,
        altitude: null,
        course: null,
        speed: null,
        horizontal_accuracy: 25,
        vertical_accuracy: null,
        course_accuracy: null,
        speed_accuracy: null,
    };

    const locationManager: TelegramLocationManager = {
        get isInited() {
            return isInited;
        },
        get isLocationAvailable() {
            return isInited;
        },
        get isAccessRequested() {
            return isAccessRequested;
        },
        get isAccessGranted() {
            return isAccessRequested && isAccessGranted;
        },
        init(callback) {
            isInited = true;
            if (callback) {
                queueMicrotask(callback);
            }
            return locationManager;
        },
        getLocation(callback) {
            isAccessRequested = true;
            isAccessGranted = true;
            queueMicrotask(() => callback({ ...mockLocation }));
            return locationManager;
        },
        openSettings() {
            console.info('[MockTelegram] LocationManager.openSettings()');
            isAccessRequested = true;
            isAccessGranted = true;
            return locationManager;
        },
    };

    return locationManager;
}

export function createMockTelegramWebApp(): TelegramWebApp {
    const backButton = createBackButton();
    const userId = getDevTelegramUserId();
    const startParam = getDevStartParam();
    const [firstName, ...lastNameParts] = getDevTelegramName().split(' ');
    const lastName = lastNameParts.join(' ') || undefined;
    const locationManager = createMockLocationManager();

    // Local mock mirrors light brutal defaults (app chrome no longer follows TG dark).
    const themeParams: TelegramThemeParams = {
        bg_color: '#E1F8A6',
        secondary_bg_color: '#ffffff',
        text_color: '#111111',
        hint_color: '#555555',
        link_color: '#7CB518',
        button_color: '#E1F8A6',
        button_text_color: '#111111',
        header_bg_color: '#E1F8A6',
        accent_text_color: '#7CB518',
        section_bg_color: '#ffffff',
        section_header_text_color: '#111111',
        subtitle_text_color: '#555555',
        destructive_text_color: '#e53935',
        section_separator_color: '#E1F8A6',
        bottom_bar_bg_color: '#E1F8A6',
    };

    const user = { id: Number(userId), first_name: firstName, last_name: lastName, language_code: 'fa' };

    return {
        initData: `user=${encodeURIComponent(JSON.stringify(user))}`,
        initDataUnsafe: {
            start_param: startParam || undefined,
            user,
        },
        themeParams,
        colorScheme: 'light',
        platform: 'web',
        isFullscreen: false,
        // Approximate iPhone-like insets so local mock can exercise safe-area CSS.
        safeAreaInset: { top: 0, bottom: 34, left: 0, right: 0 },
        contentSafeAreaInset: { top: 0, bottom: 0, left: 0, right: 0 },
        ready: () => {},
        expand: () => {},
        close: () => {
            console.info('[MockTelegram] WebApp.close()');
        },
        disableVerticalSwipes: () => {},
        enableVerticalSwipes: () => {},
        requestFullscreen: () => {},
        exitFullscreen: () => {},
        setHeaderColor: () => {},
        setBackgroundColor: () => {},
        setBottomBarColor: () => {},
        onEvent: () => {},
        offEvent: () => {},
        BackButton: backButton,
        HapticFeedback: {
            impactOccurred: () => {},
            notificationOccurred: () => {},
            selectionChanged: () => {},
        },
        LocationManager: locationManager,
        version: '9.0',
        isVersionAtLeast: (version: string) => {
            const mockMajor = 9;
            const mockMinor = 0;
            const [needMajor = 0, needMinor = 0] = version.split('.').map((p) => Number.parseInt(p, 10) || 0);
            return mockMajor > needMajor || (mockMajor === needMajor && mockMinor >= needMinor);
        },
    };
}

function pickTheme(
    t: TelegramThemeParams,
    key: keyof TelegramThemeParams,
    ...fallbacks: Array<keyof TelegramThemeParams | string>
): string | undefined {
    const direct = t[key];
    if (direct) {
        return direct;
    }
    for (const fb of fallbacks) {
        if (typeof fb === 'string' && fb.startsWith('#')) {
            return fb;
        }
        const v = t[fb as keyof TelegramThemeParams];
        if (v) {
            return v;
        }
    }
    return undefined;
}

/**
 * Sync Telegram themeParams → --tg-theme-* only.
 *
 * App chrome (--base-bg, body, primary, …) is owned by the brutalism redesign
 * via theme.css + applyBrutalShellChrome(). Never paint Telegram navy here —
 * dark clients still report #0e1621-ish bg_color and that used to leak behind
 * pastel pages through #root / gaps.
 * @see https://core.telegram.org/bots/webapps#themeparams
 */
export function applyTelegramTheme(webApp: TelegramWebApp): void {
    const t = webApp.themeParams ?? {};
    const root = document.documentElement;
    // App UI is always the light brutal palette; keep TG scheme only as metadata.
    root.dataset.colorScheme = 'light';
    root.style.setProperty('--tg-color-scheme', 'light');

    const bg = pickTheme(t, 'bg_color', '#E1F8A6')!;
    const secondary = pickTheme(t, 'secondary_bg_color', 'section_bg_color', '#ffffff')!;
    const headerBg = pickTheme(t, 'header_bg_color', 'secondary_bg_color', secondary)!;
    const bottomBar = pickTheme(t, 'bottom_bar_bg_color', 'secondary_bg_color', secondary)!;
    const text = pickTheme(t, 'text_color', '#111111')!;
    const hint = pickTheme(t, 'hint_color', 'subtitle_text_color', '#555555')!;
    const subtitle = pickTheme(t, 'subtitle_text_color', 'hint_color', hint)!;
    const link = pickTheme(t, 'link_color', 'accent_text_color', 'button_color', '#7CB518')!;
    const button = pickTheme(t, 'button_color', 'accent_text_color', '#E1F8A6')!;
    const buttonText = pickTheme(t, 'button_text_color', '#111111')!;
    const accent = pickTheme(t, 'accent_text_color', 'link_color', 'button_color', link)!;
    const section = pickTheme(t, 'section_bg_color', 'secondary_bg_color', secondary)!;
    const sectionHeader = pickTheme(t, 'section_header_text_color', 'accent_text_color', accent)!;
    const separator = pickTheme(t, 'section_separator_color', 'bg_color', bg)!;
    const destructive = pickTheme(t, 'destructive_text_color', '#e53935')!;

    // Mirror ThemeParams for any rare TG-aligned reads — do not drive app shell.
    const resolvedTg: Record<string, string> = {
        '--tg-theme-bg-color': bg,
        '--tg-theme-secondary-bg-color': secondary,
        '--tg-theme-text-color': text,
        '--tg-theme-hint-color': hint,
        '--tg-theme-link-color': link,
        '--tg-theme-button-color': button,
        '--tg-theme-button-text-color': buttonText,
        '--tg-theme-header-bg-color': headerBg,
        '--tg-theme-bottom-bar-bg-color': bottomBar,
        '--tg-theme-accent-text-color': accent,
        '--tg-theme-section-bg-color': section,
        '--tg-theme-section-header-text-color': sectionHeader,
        '--tg-theme-section-separator-color': separator,
        '--tg-theme-subtitle-text-color': subtitle,
        '--tg-theme-destructive-text-color': destructive,
    };
    for (const [cssVar, value] of Object.entries(resolvedTg)) {
        root.style.setProperty(cssVar, value);
    }

    // Light wallpaper fallbacks only (brutal chat hides wallpaper).
    applyChatWallpaperCssVars(root, button, 'light');
}

/** Sync Telegram client chrome to the current brutal shell (never TG dark navy). */
export function applyTelegramChromeColors(webApp: TelegramWebApp): void {
    const root = document.documentElement;
    const shell =
        getComputedStyle(root).getPropertyValue('--brutal-shell-bg').trim()
        || getComputedStyle(root).getPropertyValue('--base-bg').trim()
        || '#E1F8A6';

    try {
        webApp.setHeaderColor?.(shell);
        webApp.setBackgroundColor?.(shell);
        webApp.setBottomBarColor?.(shell);
    } catch {
        // Older clients may reject arbitrary hex; ignore.
    }
}

const FULLSCREEN_MIN_TOP = 56;
const FULLSCREEN_MIN_LEFT = 72;
const FULLSCREEN_MIN_RIGHT = 58;

/**
 * Sync Telegram Bot API 8+ safe-area insets into CSS variables.
 *
 * - `safeAreaInset` → device chrome (notch, home indicator, system nav buttons)
 * - `contentSafeAreaInset` → Mini App chrome (close / expand / ⋮ controls)
 *
 * Docs: https://core.telegram.org/bots/webapps#safeareainset
 *       https://core.telegram.org/bots/webapps#contentsafeareainset
 *
 * Top/left/right: sum both layers so headers never sit under Telegram controls.
 * Bottom: use the device inset so the tab bar clears the phone navigation /
 * home indicator. We request fullscreen on mobile, so the webview is
 * edge-to-edge and this inset must be applied in full (not capped).
 */
export function applyTelegramSafeArea(webApp: TelegramWebApp): void {
    const root = document.documentElement;
    const content = webApp.contentSafeAreaInset ?? { top: 0, bottom: 0, left: 0, right: 0 };
    const device = webApp.safeAreaInset ?? { top: 0, bottom: 0, left: 0, right: 0 };
    const fullscreen = Boolean(webApp.isFullscreen);

    const minTop = fullscreen ? FULLSCREEN_MIN_TOP : 0;
    const minLeft = fullscreen ? FULLSCREEN_MIN_LEFT : 0;
    const minRight = fullscreen ? FULLSCREEN_MIN_RIGHT : 0;

    const top = Math.max(content.top + device.top, minTop);
    const left = Math.max(content.left + device.left, minLeft);
    const right = Math.max(content.right + device.right, minRight);
    const bottom = Math.max(device.bottom, content.bottom, 0);

    // Raw Telegram tokens (also set by telegram-web-app.js — keep in sync for CSS fallbacks).
    root.style.setProperty('--tg-safe-area-inset-top', `${device.top}px`);
    root.style.setProperty('--tg-safe-area-inset-bottom', `${device.bottom}px`);
    root.style.setProperty('--tg-safe-area-inset-left', `${device.left}px`);
    root.style.setProperty('--tg-safe-area-inset-right', `${device.right}px`);
    root.style.setProperty('--tg-content-safe-area-inset-top', `${content.top}px`);
    root.style.setProperty('--tg-content-safe-area-inset-bottom', `${content.bottom}px`);
    root.style.setProperty('--tg-content-safe-area-inset-left', `${content.left}px`);
    root.style.setProperty('--tg-content-safe-area-inset-right', `${content.right}px`);

    root.style.setProperty('--app-safe-top', `${top}px`);
    root.style.setProperty('--app-safe-left', `${left}px`);
    root.style.setProperty('--app-safe-right', `${right}px`);
    root.style.setProperty('--app-safe-bottom', `${bottom}px`);
}

export function isTelegramMockMode(): boolean {
    return Boolean(window.__MINIAPP_CONFIG__?.telegramMock);
}

export function resolveTelegramWebApp(): TelegramWebApp {
    if (isTelegramMockMode()) {
        return createMockTelegramWebApp();
    }

    const real = window.Telegram?.WebApp;
    if (!real) {
        throw new Error('مینی‌اپ تلگرام در دسترس نیست. لطفاً از داخل تلگرام باز کنید.');
    }

    return real;
}

export function getStartParam(webApp: TelegramWebApp): string {
    if (webApp.initDataUnsafe?.start_param) {
        return String(webApp.initDataUnsafe.start_param);
    }

    const params = new URLSearchParams(window.location.search);
    const fromQuery = params.get('tgWebAppStartParam') || params.get('startapp');
    if (fromQuery) {
        return fromQuery;
    }

    const match = window.location.pathname.match(/\/miniapp\/stranger-chat\/([^/]+)\/?$/);
    if (match?.[1]) {
        return decodeURIComponent(match[1]);
    }

    return '';
}
