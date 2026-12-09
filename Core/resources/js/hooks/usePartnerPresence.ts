import { useCallback, useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import type { PartnerPresenceActivity } from '@/lib/chat-partner-presence';
import {
    clearPartnerPresenceExpiry,
    markPartnerPresenceOffline,
    markPartnerPresenceOnline,
    patchPartnerPresence,
    PRESENCE_TTL_MS,
    schedulePartnerPresenceExpiry,
    shouldAcceptPartnerOnlineUpdate,
} from '@/lib/chat-partner-presence-expiry';
import type { PartnerPresence as ApiPartnerPresence } from '@/types/api';

const TYPING_CLEAR_MS = 4000;
const NOBODY_DEFENSIVE_MS = 5000;

export function usePartnerPresenceState(
    initialPresence?: ApiPartnerPresence | null,
    partnerUserId?: number | null,
) {
    const queryClient = useQueryClient();
    const [presence, setPresence] = useState<ApiPartnerPresence | null>(initialPresence ?? null);
    const [isPartnerTyping, setIsPartnerTyping] = useState(false);
    const [recentActivity, setRecentActivity] = useState<PartnerPresenceActivity>('none');
    const [recentActivityAt, setRecentActivityAt] = useState<number | null>(null);
    const typingTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const defensiveTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        if (!initialPresence) {
            setPresence(null);

            return;
        }

        setPresence((current) => {
            if (
                partnerUserId != null
                && !shouldAcceptPartnerOnlineUpdate(partnerUserId, current, initialPresence)
            ) {
                return current;
            }

            return initialPresence;
        });
    }, [initialPresence, partnerUserId]);

    useEffect(() => {
        if (!partnerUserId || !presence?.is_online) {
            return;
        }

        schedulePartnerPresenceExpiry(queryClient, partnerUserId, presence);
    }, [partnerUserId, presence, queryClient]);

    const clearTypingTimeout = useCallback(() => {
        if (typingTimeoutRef.current) {
            clearTimeout(typingTimeoutRef.current);
            typingTimeoutRef.current = null;
        }
    }, []);

    const clearDefensiveTimeout = useCallback(() => {
        if (defensiveTimeoutRef.current) {
            clearTimeout(defensiveTimeoutRef.current);
            defensiveTimeoutRef.current = null;
        }
    }, []);

    const markRecentActivity = useCallback(
        (activity: PartnerPresenceActivity) => {
            setRecentActivity(activity);
            setRecentActivityAt(Date.now());
            clearDefensiveTimeout();
            defensiveTimeoutRef.current = setTimeout(() => {
                setRecentActivity('none');
                setRecentActivityAt(null);
            }, NOBODY_DEFENSIVE_MS);
        },
        [clearDefensiveTimeout],
    );

    const bumpPartnerOnlineFromActivity = useCallback(() => {
        if (partnerUserId == null) {
            return;
        }

        markPartnerPresenceOnline(partnerUserId);

        setPresence((current) => {
            if (!current || current.visibility !== 'Everybody') {
                return current;
            }

            const expiresAt = new Date(Date.now() + PRESENCE_TTL_MS).toISOString();
            const next = {
                ...current,
                is_online: true,
                last_seen_at: null,
                last_seen_bucket: null,
                online_expires_at: expiresAt,
            };

            schedulePartnerPresenceExpiry(queryClient, partnerUserId, next, { force: true });
            patchPartnerPresence(queryClient, partnerUserId, next);

            return next;
        });
    }, [partnerUserId, queryClient]);

    const handlePresenceUpdated = useCallback(
        (incoming: ApiPartnerPresence) => {
            if (partnerUserId == null) {
                setPresence((current) => ({
                    ...current,
                    ...incoming,
                }));

                return;
            }

            setPresence((current) => {
                if (!shouldAcceptPartnerOnlineUpdate(partnerUserId, current, incoming)) {
                    return current;
                }

                const next = {
                    ...current,
                    ...incoming,
                };

                if (incoming.is_online) {
                    markPartnerPresenceOnline(partnerUserId);
                    schedulePartnerPresenceExpiry(queryClient, partnerUserId, next, { force: true });
                } else {
                    markPartnerPresenceOffline(partnerUserId);
                    patchPartnerPresence(queryClient, partnerUserId, next);
                }

                return next;
            });
        },
        [partnerUserId, queryClient],
    );

    const handleTypingUpdated = useCallback(
        (isTyping: boolean) => {
            if (isTyping) {
                setIsPartnerTyping(true);
                markRecentActivity('typing');
                bumpPartnerOnlineFromActivity();
                clearTypingTimeout();
                typingTimeoutRef.current = setTimeout(() => {
                    setIsPartnerTyping(false);
                }, TYPING_CLEAR_MS);

                return;
            }

            setIsPartnerTyping(false);
            clearTypingTimeout();
        },
        [bumpPartnerOnlineFromActivity, clearTypingTimeout, markRecentActivity],
    );

    const handlePartnerMessage = useCallback(() => {
        markRecentActivity('message');
        bumpPartnerOnlineFromActivity();
    }, [bumpPartnerOnlineFromActivity, markRecentActivity]);

    useEffect(
        () => () => {
            clearTypingTimeout();
            clearDefensiveTimeout();
        },
        [clearDefensiveTimeout, clearTypingTimeout],
    );

    return {
        presence,
        isPartnerTyping,
        recentActivity,
        recentActivityAt,
        handlePresenceUpdated,
        handleTypingUpdated,
        handlePartnerMessage,
    };
}
