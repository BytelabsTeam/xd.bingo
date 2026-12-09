import type { QueryClient } from '@tanstack/react-query';
import type { ChatInboxItem, ChatSession, PartnerPresence } from '@/types/api';

const expiryTimers = new Map<number, ReturnType<typeof setTimeout>>();
const scheduledUntil = new Map<number, number>();
const locallyOfflineUsers = new Set<number>();

export const PRESENCE_TTL_MS = 30_000;

function buildOfflinePresence(presence: PartnerPresence | null | undefined): PartnerPresence | null {
    if (!presence) {
        return null;
    }

    return {
        ...presence,
        is_online: false,
        online_expires_at: null,
        last_seen_at: presence.last_seen_at,
    };
}

export function patchPartnerPresence(
    queryClient: QueryClient,
    userId: number,
    presence: PartnerPresence | null,
): void {
    if (!presence) {
        return;
    }

    queryClient.setQueryData<{ data: ChatInboxItem[] } | undefined>(['chat-sessions'], (prev) => {
        if (!prev?.data) {
            return prev;
        }

        const data = prev.data.map((row) =>
            row.partner.id === userId
                ? {
                      ...row,
                      partner: {
                          ...row.partner,
                          presence,
                      },
                  }
                : row,
        );

        return { ...prev, data };
    });

    queryClient.setQueriesData<ChatSession | undefined>(
        { queryKey: ['chat-session'] },
        (session) => {
            if (!session?.partner || session.partner.id !== userId) {
                return session;
            }

            return {
                ...session,
                partner: {
                    ...session.partner,
                    presence,
                },
            };
        },
    );
}

function resolveExpiryDeadline(presence: PartnerPresence): number {
    if (presence.online_expires_at) {
        return new Date(presence.online_expires_at).getTime();
    }

    return Date.now() + PRESENCE_TTL_MS;
}

export function schedulePartnerPresenceExpiry(
    queryClient: QueryClient,
    userId: number,
    presence: PartnerPresence | null | undefined,
    options?: { force?: boolean },
): void {
    if (!presence?.is_online) {
        clearPartnerPresenceExpiry(userId);

        return;
    }

    locallyOfflineUsers.delete(userId);

    const deadline = resolveExpiryDeadline(presence);
    const knownUntil = scheduledUntil.get(userId);

    if (!options?.force && knownUntil != null) {
        if (deadline > knownUntil) {
            // Fresher heartbeat from API — extend the timer.
        } else {
            return;
        }
    }

    const existing = expiryTimers.get(userId);
    if (existing) {
        clearTimeout(existing);
        expiryTimers.delete(userId);
    }

    scheduledUntil.set(userId, deadline);

    const delay = deadline - Date.now();
    const capturedPresence = presence;

    const applyOffline = () => {
        expiryTimers.delete(userId);
        scheduledUntil.delete(userId);
        locallyOfflineUsers.add(userId);
        patchPartnerPresence(queryClient, userId, buildOfflinePresence(capturedPresence));
    };

    if (delay <= 0) {
        applyOffline();

        return;
    }

    expiryTimers.set(userId, setTimeout(applyOffline, delay));
}

export function clearPartnerPresenceExpiry(userId: number): void {
    const existing = expiryTimers.get(userId);
    if (existing) {
        clearTimeout(existing);
        expiryTimers.delete(userId);
    }

    scheduledUntil.delete(userId);
}

export function markPartnerPresenceOffline(userId: number): void {
    locallyOfflineUsers.add(userId);
    clearPartnerPresenceExpiry(userId);
}

export function markPartnerPresenceOnline(userId: number): void {
    locallyOfflineUsers.delete(userId);
}

export function offlinePartnerPresence(
    presence: PartnerPresence | null | undefined,
): PartnerPresence | null {
    return buildOfflinePresence(presence);
}

export function resolveEffectivePartnerPresence(
    userId: number,
    presence: PartnerPresence | null | undefined,
): PartnerPresence | null | undefined {
    if (!presence || !locallyOfflineUsers.has(userId)) {
        return presence;
    }

    return buildOfflinePresence(presence);
}

export function shouldAcceptPartnerOnlineUpdate(
    partnerUserId: number,
    current: PartnerPresence | null | undefined,
    incoming: PartnerPresence | null | undefined,
): boolean {
    if (!incoming?.is_online) {
        return true;
    }

    if (locallyOfflineUsers.has(partnerUserId)) {
        return false;
    }

    if (!current || current.is_online) {
        return true;
    }

    const incomingDeadline = incoming.online_expires_at
        ? new Date(incoming.online_expires_at).getTime()
        : Date.now() + PRESENCE_TTL_MS;
    const knownUntil = scheduledUntil.get(partnerUserId);

    if (knownUntil != null && incomingDeadline <= knownUntil) {
        return false;
    }

    return incomingDeadline > Date.now();
}
