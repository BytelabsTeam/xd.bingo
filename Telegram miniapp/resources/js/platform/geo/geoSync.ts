import { logDebug } from '@/platform/debug/debugLog';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import {
    ensureLocationManager,
    getPermissionState,
    requestLocation,
    type TelegramLocationData,
} from '@/platform/telegram/locationManager';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import {
    clearGeoSynced,
    hasSyncedGeo,
    markGeoSynced,
} from './geoPromptStorage';
import { deleteUserGeo, putUserGeo, type UserGeoEnvelope } from './geoApi';

export type UserGeoPayload = {
    lat: number;
    lng: number;
    accuracy?: number | null;
    recordedAt: string;
};

/**
 * Contract 11.2.0 — upsert approximate device geo via `PUT geo/me` (client-member-rpc).
 * Core never echoes lat/lng back.
 */
export async function upsertUserGeo(payload: UserGeoPayload): Promise<UserGeoEnvelope> {
    logDebug('info', 'geo', 'upsertUserGeo → PUT geo/me', {
        lat: payload.lat,
        lng: payload.lng,
        accuracy: payload.accuracy ?? null,
        recordedAt: payload.recordedAt,
    });

    const result = await putUserGeo({
        lat: payload.lat,
        lng: payload.lng,
        accuracy: payload.accuracy,
        recorded_at: payload.recordedAt,
    });

    logDebug('info', 'geo', 'upsertUserGeo ok', {
        has_geo: result.geo.has_geo,
        skipped: result.skipped ?? false,
        stale: result.geo.stale,
    });

    return result;
}

/**
 * Contract 11.2.0 — clear device geo via `DELETE geo/me` when Telegram access is revoked.
 */
export async function clearUserGeo(): Promise<UserGeoEnvelope> {
    logDebug('info', 'geo', 'clearUserGeo → DELETE geo/me');
    const result = await deleteUserGeo();
    logDebug('info', 'geo', 'clearUserGeo ok', {
        has_geo: result.geo.has_geo,
        is_active: result.geo.is_active,
    });
    return result;
}

function toPayload(data: TelegramLocationData): UserGeoPayload {
    return {
        lat: data.latitude,
        lng: data.longitude,
        accuracy: data.horizontal_accuracy,
        recordedAt: new Date().toISOString(),
    };
}

/**
 * Sync Telegram LocationManager state with Core:
 * - granted → request location + PUT geo/me
 * - previously synced but now revoked → DELETE geo/me
 *
 * Must run after member RPC is ready (Echo user channel). Safe to call fire-and-forget.
 */
export async function syncGeoWithTelegram(options?: {
    telegramUserId?: string;
    /**
     * Reserved for client-side TTL / significant-move refresh policy.
     * Today a granted session always requests a fresh Telegram fix; Core soft-skips
     * writes within 60s unless move &gt; ~1.5 km.
     */
    forceRefresh?: boolean;
}): Promise<'upserted' | 'cleared' | 'noop' | 'unavailable'> {
    const webApp = resolveTelegramWebApp();
    const userId = options?.telegramUserId || getTelegramViewerId();
    const manager = await ensureLocationManager(webApp);
    const state = getPermissionState(manager);

    if (!state.supported || !state.available) {
        return 'unavailable';
    }

    if (state.accessGranted) {
        const location = await requestLocation(webApp);
        if (!location) {
            if (hasSyncedGeo(userId)) {
                await clearUserGeo();
                clearGeoSynced(userId);
                return 'cleared';
            }
            return 'noop';
        }

        await upsertUserGeo(toPayload(location));
        markGeoSynced(userId);
        return 'upserted';
    }

    if (hasSyncedGeo(userId)) {
        await clearUserGeo();
        clearGeoSynced(userId);
        return 'cleared';
    }

    return 'noop';
}
