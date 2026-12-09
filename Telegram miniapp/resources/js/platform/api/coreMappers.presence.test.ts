import { describe, expect, it } from 'vitest';
import { mapCoreProfile, mapDiscoveryPage, mapPartnerPresence } from './coreMappers';

describe('mapPartnerPresence', () => {
    it('maps Everybody online snapshot', () => {
        expect(
            mapPartnerPresence({
                visibility: 'Everybody',
                is_online: true,
                last_seen_at: null,
                last_seen_bucket: null,
                online_expires_at: '2026-07-21T12:00:30+00:00',
            }),
        ).toEqual({
            visibility: 'Everybody',
            is_online: true,
            last_seen_at: null,
            last_seen_bucket: null,
            online_expires_at: '2026-07-21T12:00:30+00:00',
        });
    });

    it('maps Everybody offline with last_seen_at', () => {
        expect(
            mapPartnerPresence({
                visibility: 'Everybody',
                is_online: false,
                last_seen_at: '2026-07-21T08:15:00+00:00',
                last_seen_bucket: null,
                online_expires_at: null,
            }),
        ).toEqual({
            visibility: 'Everybody',
            is_online: false,
            last_seen_at: '2026-07-21T08:15:00+00:00',
            last_seen_bucket: null,
            online_expires_at: null,
        });
    });

    it('maps Nobody fuzzy buckets from Core', () => {
        expect(
            mapPartnerPresence({
                visibility: 'Nobody',
                last_seen_bucket: 'Recently',
            }),
        ).toEqual({
            visibility: 'Nobody',
            last_seen_bucket: 'Recently',
        });
        expect(mapPartnerPresence({ visibility: 'Nobody', last_seen_bucket: 'WeekAgo' })?.last_seen_bucket).toBe(
            'WeekAgo',
        );
        expect(mapPartnerPresence({ visibility: 'Nobody', last_seen_bucket: 'LongAgo' })?.last_seen_bucket).toBe(
            'LongAgo',
        );
    });

    it('returns undefined for invalid or empty input', () => {
        expect(mapPartnerPresence(null)).toBeUndefined();
        expect(mapPartnerPresence(undefined)).toBeUndefined();
        expect(mapPartnerPresence({})).toBeUndefined();
        expect(mapPartnerPresence({ visibility: 'Secret' })).toBeUndefined();
    });
});

describe('mapCoreProfile presence', () => {
    it('maps presence when present', () => {
        const profile = mapCoreProfile({
            id: 42,
            display_name: 'Sara',
            presence: {
                visibility: 'Everybody',
                is_online: false,
                last_seen_at: '2026-07-21T08:15:00+00:00',
            },
        });
        expect(profile.presence).toEqual({
            visibility: 'Everybody',
            is_online: false,
            last_seen_at: '2026-07-21T08:15:00+00:00',
        });
    });

    it('omits presence when absent', () => {
        expect(mapCoreProfile({ id: 42, display_name: 'Sara' }).presence).toBeUndefined();
    });
});

describe('mapDiscoveryPage presence', () => {
    it('passes presence through on list items', () => {
        const { users } = mapDiscoveryPage({
            items: [
                {
                    id: 1,
                    display_name: 'A',
                    presence: { visibility: 'Everybody', is_online: true },
                },
                {
                    id: 2,
                    display_name: 'B',
                    presence: { visibility: 'Nobody', last_seen_bucket: 'WeekAgo' },
                },
            ],
            page: 1,
            page_size: 20,
            has_more: false,
        });

        expect(users[0]?.presence).toEqual({ visibility: 'Everybody', is_online: true });
        expect(users[1]?.presence).toEqual({ visibility: 'Nobody', last_seen_bucket: 'WeekAgo' });
    });
});
