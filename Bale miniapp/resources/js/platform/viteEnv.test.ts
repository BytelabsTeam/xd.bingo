import { afterEach, describe, expect, it, vi } from 'vitest';

describe('viteEnv runtime Core URL override', () => {
    afterEach(() => {
        vi.resetModules();
        vi.unstubAllEnvs();
        delete (globalThis as { window?: Window }).window;
    });

    it('prefers window.__MINIAPP_CONFIG__.coreBaseUrl over baked Vite localhost', async () => {
        vi.stubEnv('PROD', true);
        vi.stubEnv('VITE_NAHSENAS_CORE_BASE_URL', 'http://localhost:8093');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_HOST', 'localhost');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_PORT', '8080');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_SCHEME', 'http');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT', 'http://localhost:8093/api/broadcasting/auth');

        vi.stubGlobal('window', {
            __MINIAPP_CONFIG__: {
                coreBaseUrl: 'https://core.example.com',
                realtimeHost: 'core.example.com',
                realtimePort: '443',
                realtimeScheme: 'https',
                realtimeAuthEndpoint: 'https://core.example.com/api/broadcasting/auth',
            },
        });

        const { VITE } = await import('./viteEnv');

        expect(VITE.coreBaseUrl).toBe('https://core.example.com');
        expect(VITE.realtimeHost).toBe('core.example.com');
        expect(VITE.realtimePort).toBe('443');
        expect(VITE.realtimeScheme).toBe('https');
        expect(VITE.realtimeAuthEndpoint).toBe('https://core.example.com/api/broadcasting/auth');
    });

    it('ignores baked localhost realtime overrides in production when runtime is empty', async () => {
        vi.stubEnv('PROD', true);
        vi.stubEnv('MODE', 'production');
        vi.stubEnv('VITE_NAHSENAS_CORE_BASE_URL', 'http://localhost:8093');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_HOST', 'localhost');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_PORT', '8080');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_SCHEME', 'http');
        vi.stubEnv('VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT', 'http://localhost:8093/api/broadcasting/auth');

        vi.stubGlobal('window', {
            __MINIAPP_CONFIG__: {
                coreBaseUrl: 'https://core.example.com',
            },
        });

        const { VITE } = await import('./viteEnv');

        expect(VITE.coreBaseUrl).toBe('https://core.example.com');
        expect(VITE.realtimeHost).toBe('');
        expect(VITE.realtimePort).toBe('');
        expect(VITE.realtimeScheme).toBe('');
        expect(VITE.realtimeAuthEndpoint).toBe('');
    });
});
