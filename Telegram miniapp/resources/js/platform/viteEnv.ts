function viteEnv(key: keyof ImportMetaEnv): string {
    return String(import.meta.env[key] ?? '').trim();
}

const DEV_CORE_BASE_URL = 'http://localhost:8093';

const coreBaseUrlRaw = viteEnv('VITE_NAHSENAS_CORE_BASE_URL');

if (import.meta.env.PROD && !coreBaseUrlRaw) {
    console.error(
        '[viteEnv] VITE_NAHSENAS_CORE_BASE_URL is missing in production build. '
            + 'Set it in .env and pass it to the Docker npm-build stage.',
    );
}

export const VITE = {
    coreBaseUrl: (coreBaseUrlRaw || DEV_CORE_BASE_URL).replace(/\/$/, ''),
    realtimeHost: viteEnv('VITE_NAHSENAS_REALTIME_HOST'),
    realtimePort: viteEnv('VITE_NAHSENAS_REALTIME_PORT'),
    realtimeScheme: viteEnv('VITE_NAHSENAS_REALTIME_SCHEME'),
    realtimeAuthEndpoint: viteEnv('VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT'),
    realtimeKey: viteEnv('VITE_NAHSENAS_REALTIME_KEY'),
    telegramMock: viteEnv('VITE_TELEGRAM_MOCK'),
    appName: viteEnv('VITE_APP_NAME'),
} as const;
