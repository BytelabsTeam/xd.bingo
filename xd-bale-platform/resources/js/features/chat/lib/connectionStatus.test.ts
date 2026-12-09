import { describe, expect, it } from 'vitest';
import { resolveInboxHeaderTitle, resolveInboxHubSyncing } from './connectionStatus';

describe('resolveInboxHubSyncing', () => {
    it('shows syncing only on cold start without cached rows', () => {
        expect(
            resolveInboxHubSyncing({
                inboxLoaded: false,
                inboxFetching: true,
                inboxLength: 0,
            }),
        ).toBe(true);
    });

    it('hides syncing when cached inbox is visible during background refresh', () => {
        expect(
            resolveInboxHubSyncing({
                inboxLoaded: true,
                inboxFetching: true,
                inboxLength: 3,
            }),
        ).toBe(false);
    });
});

describe('resolveInboxHeaderTitle', () => {
    it('shows connecting label while socket is connecting', () => {
        expect(
            resolveInboxHeaderTitle({
                connection: 'connecting',
                isSyncing: false,
            }),
        ).toBe('در حال اتصال…');
    });

    it('shows connecting label while socket is reconnecting', () => {
        expect(
            resolveInboxHeaderTitle({
                connection: 'reconnecting',
                isSyncing: false,
            }),
        ).toBe('در حال اتصال…');
    });

    it('shows updating label while inbox is syncing', () => {
        expect(
            resolveInboxHeaderTitle({
                connection: 'connected',
                isSyncing: true,
            }),
        ).toBe('در حال به‌روزرسانی…');
    });

    it('shows steady title when connected and idle', () => {
        expect(
            resolveInboxHeaderTitle({
                connection: 'connected',
                isSyncing: false,
                steadyTitle: 'گفتگوها',
            }),
        ).toBe('گفتگوها');
    });
});
