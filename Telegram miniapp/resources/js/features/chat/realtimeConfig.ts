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
    const authEndpoint = VITE.realtimeAuthEndpoint;
    const key = VITE.realtimeKey;

    const realtime: RealtimeConfig = {
        ...base,
        ...(host ? { host } : {}),
        ...(port ? { port: Number(port) } : {}),
        ...(scheme ? { scheme } : {}),
        ...(authEndpoint ? { auth_endpoint: authEndpoint } : {}),
        ...(key ? { key } : {}),
    };

    // Never let the browser use Docker-internal Reverb hostnames.
    if (realtime.host === 'reverb' || realtime.host === 'nahsenas-reverb') {
        realtime.host = 'localhost';
    }

    return realtime;
}
