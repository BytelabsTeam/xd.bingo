import { describe, expect, it } from 'vitest';
import {
    formatDiscoveryLastSeen,
    formatRelativeLastSeen,
    getPresenceUi,
} from './presenceDisplay';

describe('formatRelativeLastSeen', () => {
    const now = Date.parse('2026-07-21T12:00:00+00:00');

    it('formats minute / hour / day buckets', () => {
        expect(formatRelativeLastSeen('2026-07-21T11:59:30+00:00', now)).toBe('همین الان');
        expect(formatRelativeLastSeen('2026-07-21T11:45:00+00:00', now)).toBe('15 دقیقه پیش');
        expect(formatRelativeLastSeen('2026-07-21T09:00:00+00:00', now)).toBe('3 ساعت پیش');
        expect(formatRelativeLastSeen('2026-07-19T12:00:00+00:00', now)).toBe('2 روز پیش');
        expect(formatRelativeLastSeen('2026-07-12T12:00:00+00:00', now)).toBe('یک هفته پیش');
        expect(formatRelativeLastSeen('2026-06-01T12:00:00+00:00', now)).toBe('مدتی پیش');
    });

    it('returns دیروز for previous calendar day', () => {
        const localNow = new Date(2026, 6, 21, 12, 0, 0).getTime();
        const yesterdayEvening = new Date(2026, 6, 20, 20, 0, 0).toISOString();
        expect(formatRelativeLastSeen(yesterdayEvening, localNow)).toBe('دیروز');
    });

    it('uses hours only within the same calendar day', () => {
        const localNow = new Date(2026, 6, 21, 12, 0, 0).getTime();
        const earlierToday = new Date(2026, 6, 21, 3, 0, 0).toISOString();
        expect(formatRelativeLastSeen(earlierToday, localNow)).toBe('9 ساعت پیش');
    });
});

describe('formatDiscoveryLastSeen / getPresenceUi', () => {
    it('shows online only for Everybody + is_online', () => {
        expect(getPresenceUi({ visibility: 'Everybody', is_online: true })).toEqual({ kind: 'online' });
        // Nobody + online flag still never shows the green online state
        expect(getPresenceUi({ visibility: 'Nobody', is_online: true })).toBeNull();
    });

    it('formats Everybody offline from last_seen_at', () => {
        const now = Date.parse('2026-07-21T12:00:00+00:00');
        expect(
            formatDiscoveryLastSeen(
                {
                    visibility: 'Everybody',
                    is_online: false,
                    last_seen_at: '2026-07-21T10:00:00+00:00',
                },
                now,
            ),
        ).toBe('2 ساعت پیش');
    });

    it('shows fuzzy last_seen_bucket when visibility is Nobody (3.5.0)', () => {
        expect(formatDiscoveryLastSeen({ visibility: 'Nobody', last_seen_bucket: 'Recently' })).toBe('اخیراً');
        expect(formatDiscoveryLastSeen({ visibility: 'Nobody', last_seen_bucket: 'WeekAgo' })).toBe('یک هفته پیش');
        expect(formatDiscoveryLastSeen({ visibility: 'Nobody', last_seen_bucket: 'LongAgo' })).toBe('مدتی پیش');
        expect(getPresenceUi({ visibility: 'Nobody', last_seen_bucket: 'Recently' })).toEqual({
            kind: 'last_seen',
            text: 'اخیراً',
        });
    });

    it('returns null for Nobody without a fuzzy bucket', () => {
        expect(formatDiscoveryLastSeen({ visibility: 'Nobody' })).toBeNull();
        expect(getPresenceUi({ visibility: 'Nobody', is_online: true })).toBeNull();
    });

    it('returns null without presence data', () => {
        expect(getPresenceUi(undefined)).toBeNull();
        expect(getPresenceUi({ visibility: 'Everybody', is_online: false })).toBeNull();
    });
});
