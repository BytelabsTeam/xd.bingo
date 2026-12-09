import { BROADCASTING_AUTH_URL } from '@/platform/api/endpoints';
import { VITE } from '@/platform/viteEnv';
import type { RealtimeConfig } from './types';

/** Normalize Core realtime config (bootstrap or GET /realtime/config) with optional Vite overrides. */
export function buildRealtimeConfigFromCore(
    raw: RealtimeConfig & { realtime?: RealtimeConfig },
): RealtimeConfig {
    const base = raw.realtime ?? raw;
    const host = VITE.realtimeHost;
    const port = VITE.realtimePort;
    const scheme = VITE.realtimeScheme;
    const key = VITE.realtimeKey;

    // Always authorize private channels via same-origin BFF — never browser→Core HTTP.
    // VITE auth override is ignored so a baked Core URL cannot bypass the relay.
    const authEndpoint = BROADCASTING_AUTH_URL;

    const realtime: RealtimeConfig = {
        ...base,
        ...(host ? { host } : {}),
        ...(port ? { port: Number(port) } : {}),
        ...(scheme ? { scheme } : {}),
        auth_endpoint: authEndpoint,
        ...(key ? { key } : {}),
    };

    // Never let the browser use Docker-internal Reverb hostnames.
    if (realtime.host === 'reverb' || realtime.host === 'nahsenas-reverb') {
        realtime.host = 'localhost';
    }

    return realtime;
}
