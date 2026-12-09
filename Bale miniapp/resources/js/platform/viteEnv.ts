function viteEnv(key: keyof ImportMetaEnv): string {
    return String(import.meta.env[key] ?? '').trim();
}

function runtimeConfig(): NonNullable<Window['__MINIAPP_CONFIG__']> | undefined {
    if (typeof window === 'undefined') {
        return undefined;
    }

    return window.__MINIAPP_CONFIG__;
}

function pick(...values: Array<string | null | undefined>): string {
    for (const value of values) {
        const trimmed = String(value ?? '').trim();
        if (trimmed) {
            return trimmed;
        }
    }

    return '';
}

/**
 * Vite bake-time values from a laptop `.env` are often localhost.
 * In production those must not override Core's own realtime/config response
 * (or the server-injected `__MINIAPP_CONFIG__` values).
 */
function bakedUnlessLocalProdDefault(value: string, kind: 'url' | 'host' | 'port' | 'scheme'): string {
    if (!import.meta.env.PROD || !value) {
        return value;
    }

    if (kind === 'url' || kind === 'host') {
        return /localhost|127\.0\.0\.1/i.test(value) ? '' : value;
    }
    if (kind === 'port') {
        return value === '8080' ? '' : value;
    }
    // Local Reverb is plain http; production should use Core's https (or runtime inject).
    return value === 'http' ? '' : value;
}

const DEV_CORE_BASE_URL = 'http://localhost:8093';

const bakedCoreBaseUrl = viteEnv('VITE_NAHSENAS_CORE_BASE_URL');
const runtime = runtimeConfig();

// Server-injected values (from cPanel .env via Blade) win over Vite bake-time
// locals so a laptop `pnpm run build` with localhost still works in production.
const coreBaseUrlRaw = pick(
    runtime?.coreBaseUrl,
    bakedUnlessLocalProdDefault(bakedCoreBaseUrl, 'url'),
);

if (import.meta.env.PROD && !coreBaseUrlRaw) {
    console.error(
        '[viteEnv] Core base URL missing in production. '
            + 'Set NAHSENAS_CORE_BASE_URL (and ideally VITE_NAHSENAS_CORE_BASE_URL) '
            + 'on the host .env to the public Core HTTPS origin, then open /internal/setup/restart.',
    );
}

if (
    import.meta.env.PROD
    && typeof window !== 'undefined'
    && /localhost|127\.0\.0\.1/.test(coreBaseUrlRaw || DEV_CORE_BASE_URL)
) {
    console.error(
        '[viteEnv] Mini App Core URL still points at localhost in production. '
            + 'Set NAHSENAS_CORE_BASE_URL on the host .env to the public Core HTTPS origin, then open '
            + '/internal/setup/restart so config reloads.',
    );
}

export const VITE = {
    coreBaseUrl: (coreBaseUrlRaw || DEV_CORE_BASE_URL).replace(/\/$/, ''),
    realtimeHost: pick(
        runtime?.realtimeHost,
        bakedUnlessLocalProdDefault(viteEnv('VITE_NAHSENAS_REALTIME_HOST'), 'host'),
    ),
    realtimePort: pick(
        runtime?.realtimePort,
        bakedUnlessLocalProdDefault(viteEnv('VITE_NAHSENAS_REALTIME_PORT'), 'port'),
    ),
    realtimeScheme: pick(
        runtime?.realtimeScheme,
        bakedUnlessLocalProdDefault(viteEnv('VITE_NAHSENAS_REALTIME_SCHEME'), 'scheme'),
    ),
    realtimeAuthEndpoint: pick(
        runtime?.realtimeAuthEndpoint,
        bakedUnlessLocalProdDefault(viteEnv('VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT'), 'url'),
    ),
    realtimeKey: viteEnv('VITE_NAHSENAS_REALTIME_KEY'),
    telegramMock: viteEnv('VITE_BALE_MOCK') || viteEnv('VITE_TELEGRAM_MOCK'),
    appName: viteEnv('VITE_APP_NAME'),
} as const;
