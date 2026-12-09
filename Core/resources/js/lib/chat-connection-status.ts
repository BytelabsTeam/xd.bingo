import type { RealtimeConnectionState } from '@/lib/echo';

export function resolveChatHubSyncing(params: {
    isLoading: boolean;
    itemCount: number;
}): boolean {
    return params.isLoading && params.itemCount === 0;
}

export function resolveChatConnectionSubtitle(params: {
    connectionState: RealtimeConnectionState;
    isSyncing: boolean;
    steadySubtitle?: string;
    t: (key: string) => string;
}): string {
    const { connectionState, isSyncing, steadySubtitle = '', t } = params;

    if (connectionState === 'connecting' || connectionState === 'reconnecting') {
        return t('chat.status.connecting');
    }

    if (isSyncing) {
        return t('chat.status.updating');
    }

    return steadySubtitle;
}
