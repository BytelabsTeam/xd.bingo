import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import {
    applyTelegramSafeArea,
    applyTelegramTheme,
    getStartParam,
    resolveTelegramWebApp,
} from './mockTelegramWebApp';
import { applyBrutalShellChrome, BRUTAL_PAGE_BG } from '@/features/stranger/helpers/brutalTheme';
import { useKeyboardViewportSync } from './useKeyboardViewportSync';
import { useFocusedInputVisibility } from './useFocusedInputVisibility';
import type { TelegramContextValue, TelegramWebApp } from './types';

const MOBILE_PLATFORMS = ['android', 'ios', 'android_x'];

const TelegramContext = createContext<TelegramContextValue | null>(null);

export function TelegramWebAppProvider({ children }: { children: ReactNode }) {
    const [webApp, setWebApp] = useState<TelegramWebApp>(() => resolveTelegramWebApp());
    const [isFullscreen, setIsFullscreen] = useState(false);
    const [colorScheme, setColorScheme] = useState<'light' | 'dark'>(
        () => (resolveTelegramWebApp().colorScheme === 'light' ? 'light' : 'dark'),
    );

    useKeyboardViewportSync();
    useFocusedInputVisibility();

    const syncSafeArea = useCallback(() => {
        const wa = resolveTelegramWebApp();
        setIsFullscreen(Boolean(wa.isFullscreen));
        applyTelegramSafeArea(wa);
    }, []);

    const syncTheme = useCallback(() => {
        const wa = resolveTelegramWebApp();
        // Only refresh --tg-theme-*; active screens own --brutal-shell-bg via applyBrutalShellChrome.
        applyTelegramTheme(wa);
        setColorScheme(wa.colorScheme === 'light' ? 'light' : 'dark');
        setWebApp(wa);
    }, []);

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        wa.ready();
        wa.expand();
        wa.disableVerticalSwipes?.();

        // Fullscreen only on mobile (Bot API 8.0+ requestFullscreen).
        // Desktop / web clients stay expanded height without fullscreen chrome.
        const platform = (wa.platform ?? '').toLowerCase();
        if (MOBILE_PLATFORMS.includes(platform)) {
            wa.requestFullscreen?.();
        } else if (wa.isFullscreen) {
            wa.exitFullscreen?.();
        }

        applyTelegramTheme(wa);
        applyBrutalShellChrome(BRUTAL_PAGE_BG.discover, wa);
        syncSafeArea();
        setWebApp(wa);
        setColorScheme(wa.colorScheme === 'light' ? 'light' : 'dark');

        wa.onEvent?.('fullscreenChanged', syncSafeArea);
        wa.onEvent?.('fullscreenFailed', syncSafeArea);
        wa.onEvent?.('safeAreaChanged', syncSafeArea);
        wa.onEvent?.('contentSafeAreaChanged', syncSafeArea);
        wa.onEvent?.('themeChanged', syncTheme);

        return () => {
            wa.offEvent?.('fullscreenChanged', syncSafeArea);
            wa.offEvent?.('fullscreenFailed', syncSafeArea);
            wa.offEvent?.('safeAreaChanged', syncSafeArea);
            wa.offEvent?.('contentSafeAreaChanged', syncSafeArea);
            wa.offEvent?.('themeChanged', syncTheme);
        };
    }, [syncSafeArea, syncTheme]);

    const value = useMemo<TelegramContextValue>(() => ({
        webApp,
        initData: webApp.initData,
        startParam: getStartParam(webApp),
        userId: String(webApp.initDataUnsafe.user?.id ?? ''),
        isFullscreen,
        colorScheme,
    }), [webApp, isFullscreen, colorScheme]);

    return (
        <TelegramContext.Provider value={value}>
            {children}
        </TelegramContext.Provider>
    );
}

export function useTelegramWebApp(): TelegramContextValue {
    const ctx = useContext(TelegramContext);
    if (!ctx) {
        throw new Error('useTelegramWebApp must be used within TelegramWebAppProvider');
    }
    return ctx;
}

export function refreshMockWebApp(): TelegramWebApp {
    const wa = resolveTelegramWebApp();
    applyTelegramTheme(wa);
    applyBrutalShellChrome(BRUTAL_PAGE_BG.discover, wa);
    return wa;
}
