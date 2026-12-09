import type { RealtimeConnectionState } from '@/lib/echo';
import { resolveChatConnectionSubtitle } from '@/lib/chat-connection-status';
import type { LastSeenBucket, OnlineStatusVisibility, PartnerPresence } from '@/types/api';

const NOBODY_DEFENSIVE_MS = 5000;
const PARTNER_ACTIVITY_ONLINE_MS = 30_000;

export type PartnerPresenceActivity = 'none' | 'typing' | 'message';

function bucketKey(bucket: LastSeenBucket): string {
    switch (bucket) {
        case 'Recently':
            return 'chat.status.lastSeen.recently';
        case 'WeekAgo':
            return 'chat.status.lastSeen.weekAgo';
        case 'LongAgo':
            return 'chat.status.lastSeen.longAgo';
    }
}

function formatRelativeLastSeen(
    lastSeenAt: string,
    t: (key: string, options?: Record<string, unknown>) => string,
    locale: string,
    now: Date,
): string {
    const seen = new Date(lastSeenAt);
    const diffMs = Math.max(0, now.getTime() - seen.getTime());
    const diffMinutes = Math.floor(diffMs / 60_000);
    const diffHours = Math.floor(diffMs / 3_600_000);
    const diffDays = Math.floor(diffMs / 86_400_000);

    if (diffDays >= 1) {
        return t('chat.status.lastSeen.daysAgo', { count: diffDays });
    }

    if (diffHours >= 1) {
        return t('chat.status.lastSeen.hoursAgo', { count: diffHours });
    }

    if (diffMinutes >= 1) {
        return t('chat.status.lastSeen.minutesAgo', { count: diffMinutes });
    }

    return t('chat.status.lastSeen.justNow');
}

export function resolvePartnerPresenceSubtitle(params: {
    connectionState: RealtimeConnectionState;
    isSyncing: boolean;
    presence: PartnerPresence | null | undefined;
    isPartnerTyping: boolean;
    recentActivity: PartnerPresenceActivity;
    recentActivityAt: number | null;
    t: (key: string, options?: Record<string, unknown>) => string;
    locale: string;
    now?: Date;
}): string {
    const {
        connectionState,
        isSyncing,
        presence,
        isPartnerTyping,
        recentActivity,
        recentActivityAt,
        t,
        locale,
        now = new Date(),
    } = params;

    if (connectionState !== 'connected') {
        return resolveChatConnectionSubtitle({
            connectionState,
            isSyncing,
            t,
        });
    }

    if (isSyncing) {
        return resolveChatConnectionSubtitle({
            connectionState,
            isSyncing,
            t,
        });
    }

    if (!presence) {
        return '';
    }

    const visibility = presence.visibility as OnlineStatusVisibility;

    if (visibility === 'Everybody' && (isPartnerTyping || isRecentTypingActivity(recentActivity, recentActivityAt, now))) {
        return t('chat.status.typing');
    }

    if (visibility === 'Nobody') {
        const defensiveActive =
            recentActivity !== 'none'
            && recentActivityAt != null
            && now.getTime() - recentActivityAt < NOBODY_DEFENSIVE_MS;

        if (!defensiveActive && presence.last_seen_bucket) {
            return t(bucketKey(presence.last_seen_bucket));
        }

        return t('chat.status.lastSeen.recently');
    }

    if (
        visibility === 'Everybody'
        && isRecentPartnerActivity(recentActivity, recentActivityAt, now)
    ) {
        return t('chat.status.online');
    }

    if (presence.is_online) {
        return t('chat.status.online');
    }

    if (presence.last_seen_at) {
        return formatRelativeLastSeen(presence.last_seen_at, t, locale, now);
    }

    return t('chat.status.offline');
}

function isRecentTypingActivity(
    recentActivity: PartnerPresenceActivity,
    recentActivityAt: number | null,
    now: Date,
): boolean {
    return (
        recentActivity === 'typing'
        && recentActivityAt != null
        && now.getTime() - recentActivityAt < NOBODY_DEFENSIVE_MS
    );
}

function isRecentPartnerActivity(
    recentActivity: PartnerPresenceActivity,
    recentActivityAt: number | null,
    now: Date,
): boolean {
    return (
        recentActivity !== 'none'
        && recentActivityAt != null
        && now.getTime() - recentActivityAt < PARTNER_ACTIVITY_ONLINE_MS
    );
}

export function partnerShowsOnlineIndicator(presence: PartnerPresence | null | undefined): boolean {
    return presence?.visibility === 'Everybody' && presence.is_online === true;
}

export function mergePartnerPresence(
    current: PartnerPresence | null | undefined,
    incoming: PartnerPresence,
): PartnerPresence {
    return {
        ...current,
        ...incoming,
    };
}
