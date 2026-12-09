import type { LastSeenBucket, PartnerPresence, RealtimeConnectionState } from '../types';

/** Green online dot: Everybody visibility AND currently online. */
export function isExactOnline(presence: PartnerPresence | null | undefined): boolean {
    return presence?.visibility === 'Everybody' && Boolean(presence.is_online);
}

function formatExactLastSeen(iso: string | null | undefined): string | null {
    if (!iso) {
        return null;
    }
    const ts = Date.parse(iso);
    if (Number.isNaN(ts)) {
        return null;
    }
    const diffMs = Date.now() - ts;
    if (diffMs < 60_000) {
        return 'همین الان';
    }
    if (diffMs < 3_600_000) {
        return `${Math.max(1, Math.floor(diffMs / 60_000))} دقیقه پیش`;
    }
    const date = new Date(ts);
    const now = new Date();
    const sameDay =
        date.getFullYear() === now.getFullYear() &&
        date.getMonth() === now.getMonth() &&
        date.getDate() === now.getDate();
    const time = date.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' });
    if (sameDay) {
        return `آخرین بازدید امروز ${time}`;
    }
    return `آخرین بازدید ${date.toLocaleDateString('fa-IR')}`;
}

function formatFuzzyBucket(bucket: LastSeenBucket | undefined): string | null {
    switch (bucket) {
        case 'Recently':
            return 'اخیراً';
        case 'WeekAgo':
            return 'یک هفته پیش';
        case 'LongAgo':
            return 'مدتی پیش';
        case 'just_now':
            return 'همین الان';
        case 'today':
            return 'امروز';
        case 'yesterday':
            return 'دیروز';
        case 'this_week':
            return 'این هفته';
        case 'this_month':
            return 'این ماه';
        case 'long_ago':
            return 'مدت‌ها پیش';
        default:
            return null;
    }
}

export { formatFuzzyBucket };

/**
 * Thread subtitle while WS is healthy and entry sync is idle.
 * Connection labels take priority while connecting/reconnecting.
 */
export function formatPartnerStatusLine(args: {
    connection: RealtimeConnectionState;
    hasEverConnected: boolean;
    realtimeStartFailed: boolean;
    entrySyncing: boolean;
    isTyping: boolean;
    presence: PartnerPresence | null | undefined;
}): { text: string; online: boolean } | null {
    const { connection, hasEverConnected, realtimeStartFailed, entrySyncing, isTyping, presence } = args;

    if (realtimeStartFailed && !hasEverConnected) {
        return { text: 'آفلاین', online: false };
    }
    if (connection === 'connecting' || connection === 'reconnecting') {
        return { text: connection === 'reconnecting' ? 'در حال اتصال مجدد…' : 'در حال اتصال…', online: false };
    }
    if (connection !== 'connected' && !hasEverConnected) {
        return null;
    }
    if (entrySyncing) {
        return { text: 'در حال به‌روزرسانی…', online: false };
    }
    if (isTyping) {
        return { text: 'در حال نوشتن…', online: true };
    }
    if (isExactOnline(presence)) {
        return { text: 'برخط', online: true };
    }
    if (presence?.visibility === 'Nobody') {
        const fuzzy = formatFuzzyBucket(presence.last_seen_bucket);
        return fuzzy ? { text: fuzzy, online: false } : { text: 'آخرین بازدید به‌تازگی', online: false };
    }
    const exact = formatExactLastSeen(presence?.last_seen_at);
    if (exact) {
        return { text: exact, online: false };
    }
    return { text: 'آفلاین', online: false };
}
