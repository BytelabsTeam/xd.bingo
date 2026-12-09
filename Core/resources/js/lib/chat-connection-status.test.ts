import { describe, expect, it, vi } from 'vitest';
import { resolveChatConnectionSubtitle, resolveChatHubSyncing } from '@/lib/chat-connection-status';

const t = vi.fn((key: string) => key);

describe('resolveChatHubSyncing', () => {
    it('syncs only when loading with no rows to show', () => {
        expect(resolveChatHubSyncing({ isLoading: true, itemCount: 0 })).toBe(true);
        expect(resolveChatHubSyncing({ isLoading: true, itemCount: 2 })).toBe(false);
        expect(resolveChatHubSyncing({ isLoading: false, itemCount: 0 })).toBe(false);
    });
});

describe('resolveChatConnectionSubtitle', () => {
    it('prefers connecting over syncing and steady label', () => {
        expect(
            resolveChatConnectionSubtitle({
                connectionState: 'reconnecting',
                isSyncing: true,
                steadySubtitle: 'nav.match',
                t,
            }),
        ).toBe('chat.status.connecting');
    });

    it('shows updating while syncing', () => {
        expect(
            resolveChatConnectionSubtitle({
                connectionState: 'connected',
                isSyncing: true,
                steadySubtitle: 'nav.match',
                t,
            }),
        ).toBe('chat.status.updating');
    });

    it('returns steady label when connected and idle (hub title)', () => {
        expect(
            resolveChatConnectionSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                steadySubtitle: 'nav.match',
                t,
            }),
        ).toBe('nav.match');
    });

    it('returns empty steady label for thread header mode', () => {
        expect(
            resolveChatConnectionSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                t,
            }),
        ).toBe('');
    });
});
