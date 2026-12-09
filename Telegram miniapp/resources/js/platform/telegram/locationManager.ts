import { resolveTelegramWebApp } from './mockTelegramWebApp';
import type { TelegramLocationData, TelegramLocationManager, TelegramWebApp } from './types';

const LOCATION_API_VERSION = '8.0';
const INIT_TIMEOUT_MS = 4_000;

export type LocationPermissionState = {
    supported: boolean;
    available: boolean;
    accessRequested: boolean;
    accessGranted: boolean;
};

function versionSupportsLocation(webApp: TelegramWebApp): boolean {
    if (typeof webApp.isVersionAtLeast === 'function') {
        return webApp.isVersionAtLeast(LOCATION_API_VERSION);
    }
    const raw = webApp.version ?? '';
    if (!raw) {
        return Boolean(webApp.LocationManager);
    }
    const [major = 0, minor = 0] = raw.split('.').map((p) => Number.parseInt(p, 10) || 0);
    const [needMajor, needMinor] = LOCATION_API_VERSION.split('.').map((p) => Number.parseInt(p, 10));
    return major > needMajor || (major === needMajor && minor >= needMinor);
}

function getManager(webApp: TelegramWebApp = resolveTelegramWebApp()): TelegramLocationManager | null {
    if (!versionSupportsLocation(webApp)) {
        return null;
    }
    return webApp.LocationManager ?? null;
}

/**
 * Initializes Telegram LocationManager and resolves when `isInited` is true.
 * Soft-fails (resolves null) when the client/API does not support location.
 */
export function ensureLocationManager(
    webApp: TelegramWebApp = resolveTelegramWebApp(),
): Promise<TelegramLocationManager | null> {
    const manager = getManager(webApp);
    if (!manager) {
        return Promise.resolve(null);
    }

    if (manager.isInited) {
        return Promise.resolve(manager);
    }

    return new Promise((resolve) => {
        let settled = false;
        const finish = (value: TelegramLocationManager | null) => {
            if (settled) {
                return;
            }
            settled = true;
            window.clearTimeout(timer);
            resolve(value);
        };

        const timer = window.setTimeout(() => finish(manager.isInited ? manager : null), INIT_TIMEOUT_MS);

        try {
            manager.init(() => finish(manager));
            // Some clients invoke the callback sync; if already inited, resolve now.
            if (manager.isInited) {
                finish(manager);
            }
        } catch {
            finish(null);
        }
    });
}

export function getPermissionState(
    manager: TelegramLocationManager | null,
): LocationPermissionState {
    if (!manager || !manager.isInited) {
        return {
            supported: Boolean(manager),
            available: false,
            accessRequested: false,
            accessGranted: false,
        };
    }

    return {
        supported: true,
        available: manager.isLocationAvailable,
        accessRequested: manager.isAccessRequested,
        accessGranted: manager.isAccessGranted,
    };
}

/**
 * Requests current location through Telegram (shows native prompt on first ask).
 * Returns null when denied / unavailable. Never uses `navigator.geolocation`.
 */
export function requestLocation(
    webApp: TelegramWebApp = resolveTelegramWebApp(),
): Promise<TelegramLocationData | null> {
    return ensureLocationManager(webApp).then((manager) => {
        if (!manager?.isLocationAvailable) {
            return null;
        }

        return new Promise<TelegramLocationData | null>((resolve) => {
            try {
                manager.getLocation((data) => resolve(data ?? null));
            } catch {
                resolve(null);
            }
        });
    });
}

/**
 * Opens Telegram bot location settings (Must be called from a user gesture).
 * Useful after the user previously denied access.
 */
export function openLocationSettings(
    webApp: TelegramWebApp = resolveTelegramWebApp(),
): boolean {
    const manager = getManager(webApp);
    if (!manager?.isInited || !manager.isLocationAvailable) {
        return false;
    }

    try {
        manager.openSettings();
        return true;
    } catch {
        return false;
    }
}

export type { TelegramLocationData };
