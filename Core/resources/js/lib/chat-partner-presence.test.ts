import { describe, expect, it, vi } from 'vitest';
import {
    partnerShowsOnlineIndicator,
    resolvePartnerPresenceSubtitle,
} from '@/lib/chat-partner-presence';
import type { PartnerPresence } from '@/types/api';

const t = vi.fn((key: string, options?: Record<string, unknown>) => {
    if (options?.count != null) {
        return `${key}:${options.count}`;
    }

    return key;
});

const everybodyOnline: PartnerPresence = {
    visibility: 'Everybody',
    is_online: true,
    last_seen_at: null,
    last_seen_bucket: null,
};

const everybodyOffline: PartnerPresence = {
    visibility: 'Everybody',
    is_online: false,
    last_seen_at: new Date(Date.now() - 3_600_000).toISOString(),
    last_seen_bucket: null,
};

const nobodyPresence: PartnerPresence = {
    visibility: 'Nobody',
    is_online: false,
    last_seen_at: null,
    last_seen_bucket: 'Recently',
};

describe('resolvePartnerPresenceSubtitle', () => {
    it('prefers connecting over partner presence', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connecting',
                isSyncing: false,
                presence: everybodyOnline,
                isPartnerTyping: true,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
            }),
        ).toBe('chat.status.connecting');
    });

    it('shows typing when everybody and connected', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: everybodyOnline,
                isPartnerTyping: true,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
            }),
        ).toBe('chat.status.typing');
    });

    it('shows online when connected and partner is online', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: everybodyOnline,
                isPartnerTyping: false,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
            }),
        ).toBe('chat.status.online');
    });

    it('does not show partner status when ws disconnected', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'disconnected',
                isSyncing: false,
                presence: everybodyOnline,
                isPartnerTyping: true,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
            }),
        ).toBe('');
    });

    it('ignores typing for nobody privacy', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: nobodyPresence,
                isPartnerTyping: true,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
            }),
        ).toBe('chat.status.lastSeen.recently');
    });

    it('forces fuzzy recently for nobody after recent activity within 5s', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: {
                    ...nobodyPresence,
                    last_seen_bucket: 'WeekAgo',
                },
                isPartnerTyping: false,
                recentActivity: 'message',
                recentActivityAt: Date.now(),
                t,
            }),
        ).toBe('chat.status.lastSeen.recently');
    });

    it('shows typing when everybody partner is offline in payload but recently typed', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: {
                    ...everybodyOffline,
                    last_seen_at: new Date().toISOString(),
                },
                isPartnerTyping: false,
                recentActivity: 'typing',
                recentActivityAt: Date.now(),
                t,
            }),
        ).toBe('chat.status.typing');
    });

    it('shows online when everybody partner is offline in payload but recently active', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: everybodyOffline,
                isPartnerTyping: false,
                recentActivity: 'message',
                recentActivityAt: Date.now(),
                t,
            }),
        ).toBe('chat.status.online');
    });

    it('formats relative last seen for everybody offline', () => {
        expect(
            resolvePartnerPresenceSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                presence: everybodyOffline,
                isPartnerTyping: false,
                recentActivity: 'none',
                recentActivityAt: null,
                t,
                locale: 'en',
            }),
        ).toBe('chat.status.lastSeen.hoursAgo:1');
    });
});

describe('partnerShowsOnlineIndicator', () => {
    it('shows green dot only for everybody online', () => {
        expect(partnerShowsOnlineIndicator(everybodyOnline)).toBe(true);
        expect(partnerShowsOnlineIndicator(everybodyOffline)).toBe(false);
        expect(partnerShowsOnlineIndicator(nobodyPresence)).toBe(false);
    });
});
