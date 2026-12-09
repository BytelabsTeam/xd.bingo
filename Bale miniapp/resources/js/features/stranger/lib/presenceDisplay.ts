import { formatFuzzyBucket, isExactOnline } from '@/features/chat/lib/presence';
import type { PartnerPresence } from '@/features/chat/types';

export type PresenceUi =
    | { kind: 'online' }
    | { kind: 'last_seen'; text: string };

const MINUTE_MS = 60_000;
const HOUR_MS = 3_600_000;
const DAY_MS = 86_400_000;

/** Relative last-seen labels for discovery / public profile (Persian). */
export function formatRelativeLastSeen(iso: string | null | undefined, nowMs = Date.now()): string | null {
    if (!iso) {
        return null;
    }
    const ts = Date.parse(iso);
    if (Number.isNaN(ts)) {
        return null;
    }
    const diffMs = Math.max(0, nowMs - ts);
    if (diffMs < MINUTE_MS) {
        return 'همین الان';
    }
    if (diffMs < HOUR_MS) {
        return `${Math.max(1, Math.floor(diffMs / MINUTE_MS))} دقیقه پیش`;
    }

    const startOfToday = new Date(nowMs);
    startOfToday.setHours(0, 0, 0, 0);
    const startOfYesterday = new Date(startOfToday);
    startOfYesterday.setDate(startOfYesterday.getDate() - 1);

    if (ts >= startOfToday.getTime()) {
        return `${Math.max(1, Math.floor(diffMs / HOUR_MS))} ساعت پیش`;
    }
    if (ts >= startOfYesterday.getTime()) {
        return 'دیروز';
    }

    const days = Math.floor(diffMs / DAY_MS);
    if (days < 7) {
        return `${Math.max(1, days)} روز پیش`;
    }
    if (days < 14) {
        return 'یک هفته پیش';
    }
    return 'مدتی پیش';
}

export function formatDiscoveryLastSeen(
    presence: PartnerPresence | null | undefined,
    nowMs = Date.now(),
): string | null {
    if (!presence) {
        return null;
    }
    // Contract 3.5.0: Nobody hides exact online/timestamp — show fuzzy bucket when present.
    if (presence.visibility === 'Nobody') {
        return formatFuzzyBucket(presence.last_seen_bucket);
    }
    return formatRelativeLastSeen(presence.last_seen_at, nowMs);
}

export function getPresenceUi(
    presence: PartnerPresence | null | undefined,
    nowMs = Date.now(),
): PresenceUi | null {
    if (!presence) {
        return null;
    }
    if (isExactOnline(presence)) {
        return { kind: 'online' };
    }
    const text = formatDiscoveryLastSeen(presence, nowMs);
    if (!text) {
        return null;
    }
    return { kind: 'last_seen', text };
}
