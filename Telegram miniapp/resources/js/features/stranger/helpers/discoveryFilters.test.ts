import { describe, expect, it } from 'vitest';
import { mapDiscoveryFilters, mapDiscoveryListMeta, mapDiscoveryPage } from '@/platform/api/coreMappers';
import {
    discoveryFiltersDraftFromStored,
    hasActiveDiscoveryFilters,
    toDiscoveryFiltersPayload,
} from '../helpers/discoveryFilters';

describe('mapDiscoveryFilters', () => {
    it('returns null when all filter fields are empty', () => {
        expect(mapDiscoveryFilters(null)).toBeNull();
        expect(mapDiscoveryFilters({
            age_min: null,
            age_max: null,
            province_id: null,
            city_id: null,
        })).toBeNull();
    });

    it('maps age and province bounds', () => {
        expect(mapDiscoveryFilters({
            age_min: 18,
            age_max: 30,
            province_id: 8,
            city_id: null,
        })).toEqual({
            age_min: 18,
            age_max: 30,
            province_id: 8,
            city_id: null,
        });
    });
});

describe('mapDiscoveryListMeta', () => {
    it('maps exhausted and filters', () => {
        const meta = mapDiscoveryListMeta({
            period_id: 'p1',
            expires_at: '2099-01-01T00:00:00Z',
            refresh_in_seconds: 120,
            exhausted: true,
            filters: { age_min: 20, age_max: 25, province_id: null, city_id: null },
            max_unlocked_page: 0,
        });
        expect(meta.exhausted).toBe(true);
        expect(meta.filters).toEqual({
            age_min: 20,
            age_max: 25,
            province_id: null,
            city_id: null,
        });
        expect(meta.max_unlocked_page).toBe(0);
    });
});

describe('mapDiscoveryPage', () => {
    it('includes exhausted and filters on the page payload', () => {
        const page = mapDiscoveryPage({
            items: [{ id: 1, display_name: 'A' }],
            page: 1,
            page_size: 50,
            has_more: false,
            period_id: 'p1',
            expires_at: '2099-01-01T00:00:00Z',
            exhausted: false,
            filters: { age_min: 18, age_max: 30, province_id: 3, city_id: null },
        });
        expect(page.exhausted).toBe(false);
        expect(page.filters).toEqual({
            age_min: 18,
            age_max: 30,
            province_id: 3,
            city_id: null,
        });
        expect(page.users[0]?.user_id).toBe(1);
    });
});

describe('discoveryFilters helpers', () => {
    it('detects active filters', () => {
        expect(hasActiveDiscoveryFilters(null)).toBe(false);
        expect(hasActiveDiscoveryFilters({
            age_min: 18,
            age_max: 30,
            province_id: null,
            city_id: null,
        })).toBe(true);
        expect(hasActiveDiscoveryFilters({
            age_min: null,
            age_max: null,
            province_id: 4,
            city_id: null,
        })).toBe(true);
    });

    it('drafts default age 18–30 when stored age is missing', () => {
        expect(discoveryFiltersDraftFromStored(null)).toEqual({
            ageMin: 18,
            ageMax: 30,
            provinceId: '',
        });
        expect(discoveryFiltersDraftFromStored({
            age_min: null,
            age_max: null,
            province_id: 9,
            city_id: null,
        })).toEqual({
            ageMin: 18,
            ageMax: 30,
            provinceId: '9',
        });
    });

    it('builds PUT payload from draft controls', () => {
        expect(toDiscoveryFiltersPayload(18, 30, '')).toEqual({
            age_min: 18,
            age_max: 30,
            province_id: null,
            city_id: null,
        });
        expect(toDiscoveryFiltersPayload(20, 40, '12')).toEqual({
            age_min: 20,
            age_max: 40,
            province_id: 12,
            city_id: null,
        });
    });
});
