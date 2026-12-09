import { ApiError } from '@/platform/api/client';
import { isFeatureDisabledError } from '@/platform/errors/featureDisabled';

/**
 * Distinguishes an *infrastructure* failure (Nahsenas Core is down / unreachable,
 * or the mini-app backend itself faulted) from a *logical* one that a user can act
 * on (validation, insufficient balance, onboarding gate, auth, …).
 *
 * The backend collapses every upstream Core outage — a 5xx from Core or a raw
 * connection failure — into an HTTP 502 (see `ApiController::respond`). A hard
 * 500/503/504 from our own stack, or a browser-level `fetch` rejection when the
 * server can't be reached at all, mean the same thing to the user: "the service
 * is temporarily unavailable, this is on us, try again shortly."
 *
 * 4xx responses are deliberately NOT treated as unavailability — they carry a
 * meaningful, user-facing message and must flow through the normal error paths.
 */
const NETWORK_ERROR_RE = /failed to fetch|load failed|network\s*error|networkerror|connection|err_/i;

const UNAVAILABLE_STATUSES = new Set([500, 502, 503, 504]);

export function isCoreUnavailableError(err: unknown): boolean {
    if (isFeatureDisabledError(err)) {
        return false;
    }

    if (err instanceof ApiError) {
        // status 0 == the request never got a response (aborted / offline).
        return err.status === 0 || UNAVAILABLE_STATUSES.has(err.status);
    }

    // A raw `fetch` rejection (server unreachable, DNS failure, offline) surfaces
    // as a TypeError; other transports may throw a generic Error with the same
    // wording. Match on the message so both are covered.
    if (err instanceof Error) {
        return NETWORK_ERROR_RE.test(err.message);
    }

    return false;
}
