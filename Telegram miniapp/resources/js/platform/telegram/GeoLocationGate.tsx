import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { GeoLocationPromptScreen } from '@/components/layout/GeoLocationPromptScreen';
import { logDebug } from '@/platform/debug/debugLog';
import {
    hasSkippedGeoPrompt,
    markGeoPromptSkipped,
    markGeoSynced,
} from '@/platform/geo/geoPromptStorage';
import { syncGeoWithTelegram, upsertUserGeo } from '@/platform/geo/geoSync';
import { hideXdSplash } from '@/platform/splash';
import {
    ensureLocationManager,
    getPermissionState,
    openLocationSettings,
    requestLocation,
} from './locationManager';
import { useTelegramWebApp } from './TelegramWebAppProvider';

type GatePhase = 'checking' | 'prompt' | 'allowed';

/**
 * Optional gate after Telegram auth: asks once for LocationManager access.
 * Skip is remembered per Telegram user; grant/revoke sync goes through geoSync.
 */
export function GeoLocationGate({ children }: { children: ReactNode }) {
    const { webApp, userId } = useTelegramWebApp();
    const [phase, setPhase] = useState<GatePhase>('checking');
    const [enabling, setEnabling] = useState(false);
    const [needsSettings, setNeedsSettings] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);

    const finishAllowed = useCallback(() => {
        setPhase('allowed');
    }, []);

    const acceptGrantedLocation = useCallback(async () => {
        const location = await requestLocation(webApp);
        if (!location) {
            return false;
        }
        // Mark locally so revoke → clear works; Core PUT waits for member RPC
        // (Echo may not be up yet while this gate is showing — fire-and-forget).
        markGeoSynced(userId);
        void upsertUserGeo({
            lat: location.latitude,
            lng: location.longitude,
            accuracy: location.horizontal_accuracy,
            recordedAt: new Date().toISOString(),
        }).catch((err) => {
            logDebug('warn', 'geo', 'upsert after grant failed (bootstrap sync will retry)', {
                err: String(err),
            });
        });
        webApp.HapticFeedback?.notificationOccurred?.('success');
        finishAllowed();
        return true;
    }, [webApp, userId, finishAllowed]);

    useEffect(() => {
        let cancelled = false;

        void (async () => {
            const manager = await ensureLocationManager(webApp);
            if (cancelled) {
                return;
            }

            const state = getPermissionState(manager);

            // Desktop / unsupported clients: soft-fail — never block the app.
            if (!state.supported || !state.available) {
                setPhase('allowed');
                return;
            }

            if (state.accessGranted) {
                void syncGeoWithTelegram({ telegramUserId: userId, forceRefresh: true });
                setPhase('allowed');
                return;
            }

            if (hasSkippedGeoPrompt(userId)) {
                // User may have enabled Geolocation from the bot profile after skipping.
                void syncGeoWithTelegram({ telegramUserId: userId });
                setPhase('allowed');
                return;
            }

            if (state.accessRequested && !state.accessGranted) {
                setNeedsSettings(true);
                setStatusMessage('دسترسی موقعیت قبلاً رد شده. از تنظیمات تلگرام روشن کن.');
            }

            hideXdSplash();
            setPhase('prompt');
        })();

        return () => {
            cancelled = true;
        };
    }, [webApp, userId]);

    // If the user toggles Geolocation in the bot profile while the prompt is open.
    useEffect(() => {
        if (phase !== 'prompt') {
            return;
        }

        const onUpdated = () => {
            void (async () => {
                const manager = await ensureLocationManager(webApp);
                const state = getPermissionState(manager);
                if (state.accessGranted) {
                    await acceptGrantedLocation();
                }
            })();
        };

        webApp.onEvent?.('locationManagerUpdated', onUpdated);
        return () => {
            webApp.offEvent?.('locationManagerUpdated', onUpdated);
        };
    }, [phase, webApp, acceptGrantedLocation]);

    const handleSkip = useCallback(() => {
        markGeoPromptSkipped(userId);
        finishAllowed();
    }, [userId, finishAllowed]);

    const handleEnable = useCallback(() => {
        if (enabling) {
            return;
        }

        setEnabling(true);
        setStatusMessage(null);

        void (async () => {
            try {
                if (needsSettings) {
                    const manager = await ensureLocationManager(webApp);
                    const state = getPermissionState(manager);
                    if (state.accessGranted) {
                        const ok = await acceptGrantedLocation();
                        if (!ok) {
                            setStatusMessage('موقعیت دریافت نشد. یک‌بار دیگر تلاش کن.');
                        }
                        return;
                    }

                    const opened = openLocationSettings(webApp);
                    if (!opened) {
                        setStatusMessage('الان نمی‌تونیم تنظیمات رو باز کنیم. بعداً از پروفایل بات روشن کن.');
                        return;
                    }

                    setStatusMessage('اگر موقعیت را روشن کردی، دوباره همین دکمه را بزن.');
                    return;
                }

                const granted = await acceptGrantedLocation();
                if (granted) {
                    return;
                }

                // Denied on first prompt — next tap opens Telegram settings.
                setNeedsSettings(true);
                setStatusMessage('اجازه داده نشد. می‌تونی از تنظیمات تلگرام روشن کنی یا بعداً بیای.');
                webApp.HapticFeedback?.notificationOccurred?.('warning');
            } finally {
                setEnabling(false);
            }
        })();
    }, [enabling, needsSettings, webApp, acceptGrantedLocation]);

    if (phase === 'allowed') {
        return <>{children}</>;
    }

    if (phase === 'prompt') {
        return (
            <GeoLocationPromptScreen
                enabling={enabling}
                needsSettings={needsSettings}
                statusMessage={statusMessage}
                onEnable={handleEnable}
                onSkip={handleSkip}
            />
        );
    }

    // Keep XD splash visible while we resolve LocationManager.
    return null;
}
