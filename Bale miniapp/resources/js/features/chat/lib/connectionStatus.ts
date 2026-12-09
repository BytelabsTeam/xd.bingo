import type { RealtimeConnectionState } from '../types';

export function resolveInboxHubSyncing(params: {
    inboxLoaded: boolean;
    inboxFetching: boolean;
    inboxLength: number;
}): boolean {
    const { inboxLoaded, inboxFetching, inboxLength } = params;

    return (!inboxLoaded && inboxFetching) || (inboxLength === 0 && inboxFetching);
}

export function resolveInboxHeaderTitle(params: {
    connection: RealtimeConnectionState;
    isSyncing: boolean;
    steadyTitle?: string;
}): string {
    const { connection, isSyncing, steadyTitle = 'گفتگوها' } = params;

    if (connection === 'connecting' || connection === 'reconnecting') {
        return 'در حال اتصال…';
    }

    if (isSyncing) {
        return 'در حال به‌روزرسانی…';
    }

    return steadyTitle;
}
