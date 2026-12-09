import { apiDelete, apiGet, apiPut } from '@/platform/api/client';

/** Contract 11.2.0 — logical RPC path (via `client-member-rpc`, never raw HTTP). */
export const GEO_ME_PATH = '/geo/me';

export type UserGeoStatus = {
    has_geo: boolean;
    is_active: boolean;
    updated_at: string | null;
    stale: boolean;
    source: string | null;
};

export type UserGeoEnvelope = {
    ok: boolean;
    geo: UserGeoStatus;
    /** Present when Core soft-skipped a write (60s / &lt;~1.5km). */
    skipped?: boolean;
};

export type UserGeoUpsertBody = {
    lat: number;
    lng: number;
    accuracy?: number | null;
    recorded_at?: string;
};

function normalizeStatus(raw: Record<string, unknown> | null | undefined): UserGeoStatus {
    const geo = (raw && typeof raw === 'object' ? raw : {}) as Record<string, unknown>;
    return {
        has_geo: Boolean(geo.has_geo),
        is_active: Boolean(geo.is_active),
        updated_at: typeof geo.updated_at === 'string' ? geo.updated_at : null,
        stale: Boolean(geo.stale),
        source: typeof geo.source === 'string' ? geo.source : null,
    };
}

function normalizeEnvelope(raw: Record<string, unknown>): UserGeoEnvelope {
    const geoRaw = (raw.geo && typeof raw.geo === 'object'
        ? raw.geo
        : raw) as Record<string, unknown>;
    return {
        ok: raw.ok !== false,
        geo: normalizeStatus(geoRaw),
        skipped: raw.skipped === true ? true : undefined,
    };
}

/**
 * PUT geo/me — store approximate device geo (Core quantizes; never returns lat/lng).
 * Transport: WebSocket `client-member-rpc` (api client routes Core product paths).
 */
export async function putUserGeo(body: UserGeoUpsertBody): Promise<UserGeoEnvelope> {
    const payload: Record<string, unknown> = {
        lat: body.lat,
        lng: body.lng,
    };
    if (body.accuracy != null && Number.isFinite(body.accuracy)) {
        payload.accuracy = body.accuracy;
    }
    if (body.recorded_at) {
        payload.recorded_at = body.recorded_at;
    }

    const raw = await apiPut<Record<string, unknown>>(GEO_ME_PATH, payload);
    return normalizeEnvelope(raw ?? {});
}

/** DELETE geo/me — revoke / clear stored device geo. */
export async function deleteUserGeo(): Promise<UserGeoEnvelope> {
    const raw = await apiDelete<Record<string, unknown>>(GEO_ME_PATH);
    return normalizeEnvelope(raw ?? {});
}

/** GET geo/me — status only (has_geo / is_active / stale / source). */
export async function fetchUserGeoStatus(): Promise<UserGeoEnvelope> {
    const raw = await apiGet<Record<string, unknown>>(GEO_ME_PATH);
    return normalizeEnvelope(raw ?? {});
}
