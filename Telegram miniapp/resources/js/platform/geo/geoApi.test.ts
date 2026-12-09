import { beforeEach, describe, expect, it, vi } from 'vitest';

const apiPut = vi.fn();
const apiDelete = vi.fn();
const apiGet = vi.fn();

vi.mock('@/platform/api/client', () => ({
    apiPut: (...args: unknown[]) => apiPut(...args),
    apiDelete: (...args: unknown[]) => apiDelete(...args),
    apiGet: (...args: unknown[]) => apiGet(...args),
}));

describe('geoApi (contract 11.2.0)', () => {
    beforeEach(() => {
        apiPut.mockReset();
        apiDelete.mockReset();
        apiGet.mockReset();
    });

    it('PUT geo/me sends lat/lng and optional accuracy + recorded_at', async () => {
        apiPut.mockResolvedValue({
            ok: true,
            geo: {
                has_geo: true,
                is_active: true,
                updated_at: '2026-04-11T16:00:01.000Z',
                stale: false,
                source: 'telegram',
            },
        });

        const { putUserGeo } = await import('./geoApi');
        const result = await putUserGeo({
            lat: 35.6892,
            lng: 51.389,
            accuracy: 25,
            recorded_at: '2026-04-11T16:00:00.000Z',
        });

        expect(apiPut).toHaveBeenCalledWith('/geo/me', {
            lat: 35.6892,
            lng: 51.389,
            accuracy: 25,
            recorded_at: '2026-04-11T16:00:00.000Z',
        });
        expect(result.geo.has_geo).toBe(true);
        expect(result.geo.source).toBe('telegram');
        expect(result).not.toHaveProperty('lat');
    });

    it('DELETE geo/me clears status', async () => {
        apiDelete.mockResolvedValue({
            ok: true,
            geo: {
                has_geo: false,
                is_active: false,
                updated_at: '2026-04-11T16:00:02.000Z',
                stale: false,
                source: 'telegram',
            },
        });

        const { deleteUserGeo } = await import('./geoApi');
        const result = await deleteUserGeo();

        expect(apiDelete).toHaveBeenCalledWith('/geo/me');
        expect(result.geo.has_geo).toBe(false);
        expect(result.geo.is_active).toBe(false);
    });

    it('GET geo/me returns status envelope', async () => {
        apiGet.mockResolvedValue({
            ok: true,
            geo: {
                has_geo: true,
                is_active: true,
                updated_at: '2026-04-11T16:00:01.000Z',
                stale: true,
                source: 'telegram',
            },
            skipped: true,
        });

        const { fetchUserGeoStatus } = await import('./geoApi');
        const result = await fetchUserGeoStatus();

        expect(apiGet).toHaveBeenCalledWith('/geo/me');
        expect(result.geo.stale).toBe(true);
        expect(result.skipped).toBe(true);
    });
});
