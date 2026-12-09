import { apiRequest } from '@/platform/api/client';
import { SESSION_OPEN_URL } from '@/platform/api/endpoints';
import { logDebug } from '@/platform/debug/debugLog';

let notifiedThisLoad = false;

/**
 * Ask the platform to send a /start-like bot message (throttled server-side).
 * Fire-and-forget — never blocks Mini App bootstrap.
 */
export function notifyBotSessionOpen(): void {
    if (notifiedThisLoad) {
        return;
    }
    notifiedThisLoad = true;

    void apiRequest<{ sent: boolean }>(SESSION_OPEN_URL, { method: 'POST', body: '{}' })
        .then((data) => {
            logDebug('info', 'session-open', 'Bot welcome ping', { sent: data?.sent ?? null });
        })
        .catch((err) => {
            logDebug('warn', 'session-open', 'Bot welcome ping failed', { err: String(err) });
        });
}

/** Test helper — reset the once-per-load guard. */
export function resetBotSessionOpenGuardForTests(): void {
    notifiedThisLoad = false;
}
