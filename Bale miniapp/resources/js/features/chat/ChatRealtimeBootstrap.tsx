import { loadInbox } from './controllers/chatController';
import { ensureRealtime } from './controllers/realtimeController';
import type { RealtimeConfig } from './types';

export interface StartChatRealtimeOptions {
    realtimeConfig?: RealtimeConfig;
    /** When false, skip inbox/sessions fetch on WS connect (cold start). Default true. */
    loadInboxOnConnect?: boolean;
}

/**
 * Idempotent: starts Echo + user channel.
 * Cold start is invoked from `bootstrapController` with `bootstrap.realtime` — do not
 * auto-start here or a race will hit `GET /realtime/config` before bootstrap finishes.
 * Channel auth uses the normal member Sanctum token (not a separate bridge mint).
 */
export function startChatRealtime(options: StartChatRealtimeOptions = {}): void {
    const loadInboxOnConnect = options.loadInboxOnConnect !== false;
    void ensureRealtime({
        realtimeConfig: options.realtimeConfig,
        onInboxEvent: () => void loadInbox(),
        onConnected: loadInboxOnConnect ? () => void loadInbox() : undefined,
    });
}

/** Reserved mount point — cold start WS is triggered after bootstrap, not on first paint. */
export function ChatRealtimeBootstrap() {
    return null;
}
