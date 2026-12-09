import { useCallback, useEffect, useRef, useState } from 'react';
import { markSessionRead as realtimeMarkSessionRead } from '@/lib/realtime-commands';
import type { ChatMessage } from '@/types/api';
import type { QueryClient } from '@tanstack/react-query';

const SCROLL_BOTTOM_THRESHOLD = 80;
const MARK_READ_DEBOUNCE_MS = 300;

export function useChatScrollManager(params: {
    sessionId: number | null;
    sessionLoading: boolean;
    messages: ChatMessage[];
    memberId: number | undefined;
    hasMore: boolean;
    loadingMore: boolean;
    loadOlder: () => Promise<number>;
    listRef: React.RefObject<HTMLDivElement | null>;
    topSentinelRef: React.RefObject<HTMLDivElement | null>;
    bottomRef: React.RefObject<HTMLDivElement | null>;
    runProgrammaticScroll: (fn: () => void) => void;
    wsConnected: boolean;
    queryClient: QueryClient;
    onActionMenuClose?: () => void;
}) {
    const {
        sessionId,
        sessionLoading,
        messages,
        memberId,
        hasMore,
        loadingMore,
        loadOlder,
        listRef,
        topSentinelRef,
        bottomRef,
        runProgrammaticScroll,
        wsConnected,
        queryClient,
        onActionMenuClose,
    } = params;

    const isAtBottomRef = useRef(true);
    const prevMaxMessageIdRef = useRef(0);
    const initialScrollDoneRef = useRef(false);
    const loadingOlderRef = useRef(false);
    const canLoadOlderRef = useRef(false);
    const loadOlderCooldownUntilRef = useRef(0);
    const lastMarkedReadIdRef = useRef(0);
    const pendingReadMaxIdRef = useRef(0);
    const readCoalesceTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const onActionMenuCloseRef = useRef(onActionMenuClose);
    const lastScrollTopRef = useRef(0);

    onActionMenuCloseRef.current = onActionMenuClose;
    const initialLoadUntilRef = useRef(0);

    const [isAtBottom, setIsAtBottom] = useState(true);
    const [unreadBelowCount, setUnreadBelowCount] = useState(0);

    const resetScrollState = useCallback(() => {
        prevMaxMessageIdRef.current = 0;
        initialScrollDoneRef.current = false;
        canLoadOlderRef.current = false;
        isAtBottomRef.current = true;
        setIsAtBottom(true);
        setUnreadBelowCount(0);
        lastMarkedReadIdRef.current = 0;
        pendingReadMaxIdRef.current = 0;
        if (readCoalesceTimerRef.current) {
            clearTimeout(readCoalesceTimerRef.current);
            readCoalesceTimerRef.current = null;
        }
        initialLoadUntilRef.current = 0;
    }, []);

    const checkIsAtBottom = useCallback(() => {
        const list = listRef.current;
        if (!list) return true;
        return list.scrollHeight - list.scrollTop - list.clientHeight < SCROLL_BOTTOM_THRESHOLD;
    }, [listRef]);

    const scrollToBottom = useCallback(
        (behavior: ScrollBehavior = 'smooth') => {
            const list = listRef.current;
            if (!list) return;
            runProgrammaticScroll(() => {
                list.scrollTo({ top: list.scrollHeight, behavior });
                bottomRef.current?.scrollIntoView({ block: 'end', behavior });
            });
        },
        [listRef, bottomRef, runProgrammaticScroll],
    );

    const scrollToSentMessage = useCallback(() => {
        requestAnimationFrame(() => {
            scrollToBottom('smooth');
            isAtBottomRef.current = true;
            setIsAtBottom(true);
            setUnreadBelowCount(0);
        });
    }, [scrollToBottom]);

    const markSessionReadUpTo = useCallback(
        (messageId: number) => {
            if (!sessionId || messageId <= lastMarkedReadIdRef.current) {
                return;
            }

            pendingReadMaxIdRef.current = Math.max(pendingReadMaxIdRef.current, messageId);

            if (readCoalesceTimerRef.current) {
                clearTimeout(readCoalesceTimerRef.current);
            }

            readCoalesceTimerRef.current = window.setTimeout(() => {
                readCoalesceTimerRef.current = null;

                void (async () => {
                    const targetId = pendingReadMaxIdRef.current;
                    pendingReadMaxIdRef.current = 0;

                    if (!sessionId || targetId <= lastMarkedReadIdRef.current) {
                        return;
                    }

                    const rollbackId = lastMarkedReadIdRef.current;
                    lastMarkedReadIdRef.current = targetId;

                    try {
                        await realtimeMarkSessionRead(sessionId, targetId, wsConnected);
                        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
                    } catch {
                        lastMarkedReadIdRef.current = rollbackId;
                        pendingReadMaxIdRef.current = Math.max(pendingReadMaxIdRef.current, targetId);
                    }
                })();
            }, MARK_READ_DEBOUNCE_MS);
        },
        [sessionId, queryClient, wsConnected],
    );

    const handleLoadOlder = useCallback(async () => {
        const list = listRef.current;
        const prevHeight = list?.scrollHeight ?? 0;
        const prevTop = list?.scrollTop ?? 0;
        try {
            const added = await loadOlder();
            if (added > 0 && list) {
                runProgrammaticScroll(() => {
                    list.scrollTop = prevTop + (list.scrollHeight - prevHeight);
                });
            }
        } finally {
            loadOlderCooldownUntilRef.current = Date.now() + 400;
        }
    }, [loadOlder, listRef, runProgrammaticScroll]);

    const handleJumpToBottom = useCallback(() => {
        scrollToBottom('smooth');
        setUnreadBelowCount(0);
        isAtBottomRef.current = true;
        setIsAtBottom(true);
        if (messages.length > 0) {
            const serverIds = messages.filter((m) => m.id > 0).map((m) => m.id);
            if (serverIds.length > 0) {
                markSessionReadUpTo(Math.max(...serverIds));
            }
        }
    }, [scrollToBottom, messages, markSessionReadUpTo]);

    useEffect(() => {
        if (sessionLoading || !sessionId) {
            return;
        }

        const list = listRef.current;
        if (!list) {
            return;
        }

        const onScroll = () => {
            const atBottom = checkIsAtBottom();
            isAtBottomRef.current = atBottom;
            setIsAtBottom(atBottom);
            if (atBottom) {
                setUnreadBelowCount(0);
            }

            const scrollTop = list.scrollTop;
            if (Math.abs(scrollTop - lastScrollTopRef.current) > 2) {
                onActionMenuCloseRef.current?.();
            }
            lastScrollTopRef.current = scrollTop;
        };

        const atBottom = checkIsAtBottom();
        isAtBottomRef.current = atBottom;
        setIsAtBottom(atBottom);
        lastScrollTopRef.current = list.scrollTop;

        list.addEventListener('scroll', onScroll, { passive: true });
        return () => list.removeEventListener('scroll', onScroll);
    }, [sessionId, sessionLoading, checkIsAtBottom, listRef]);

    useEffect(() => {
        if (sessionLoading || !sessionId) {
            return;
        }

        const list = listRef.current;
        if (!list) {
            return;
        }

        const observer = new ResizeObserver(() => {
            const duringInitialLoad = Date.now() < initialLoadUntilRef.current;
            if (!isAtBottomRef.current && !duringInitialLoad) {
                return;
            }
            runProgrammaticScroll(() => {
                list.scrollTo({ top: list.scrollHeight, behavior: 'auto' });
                bottomRef.current?.scrollIntoView({ block: 'end', behavior: 'auto' });
            });
        });

        observer.observe(list);
        return () => observer.disconnect();
    }, [sessionId, sessionLoading, runProgrammaticScroll, listRef, bottomRef]);

    useEffect(() => {
        const root = listRef.current;
        const sentinel = topSentinelRef.current;
        if (!root || !sentinel || !hasMore || !sessionId) return;

        const observer = new IntersectionObserver(
            (entries) => {
                const entry = entries[0];
                if (!entry?.isIntersecting) return;
                if (!canLoadOlderRef.current || !initialScrollDoneRef.current) return;
                if (Date.now() < loadOlderCooldownUntilRef.current) return;
                if (loadingMore || loadingOlderRef.current) return;
                if (root.scrollHeight <= root.clientHeight + 1) return;

                loadingOlderRef.current = true;
                void handleLoadOlder().finally(() => {
                    loadingOlderRef.current = false;
                });
            },
            { root, threshold: 0 },
        );

        observer.observe(sentinel);
        return () => observer.disconnect();
    }, [sessionId, hasMore, loadingMore, handleLoadOlder, messages.length, listRef, topSentinelRef]);

    useEffect(() => {
        if (messages.length === 0) {
            prevMaxMessageIdRef.current = 0;
            initialScrollDoneRef.current = false;
            return;
        }

        const serverIds = messages.filter((m) => m.id > 0).map((m) => m.id);
        if (serverIds.length === 0) {
            return;
        }

        const maxId = Math.max(...serverIds);

        if (!initialScrollDoneRef.current) {
            initialScrollDoneRef.current = true;
            prevMaxMessageIdRef.current = maxId;
            initialLoadUntilRef.current = Date.now() + 2000;
            canLoadOlderRef.current = false;
            requestAnimationFrame(() => {
                scrollToBottom('auto');
                requestAnimationFrame(() => {
                    canLoadOlderRef.current = true;
                });
            });
            setUnreadBelowCount(0);
            return;
        }

        const newAtEnd = messages.filter(
            (m) => m.id > prevMaxMessageIdRef.current && m.sender_id !== memberId,
        );
        prevMaxMessageIdRef.current = maxId;

        if (newAtEnd.length === 0) return;

        if (isAtBottomRef.current) {
            requestAnimationFrame(() =>
                scrollToBottom(newAtEnd.length > 0 && messages.length > 1 ? 'smooth' : 'auto'),
            );
            setUnreadBelowCount(0);
        } else {
            setUnreadBelowCount((count) => count + newAtEnd.length);
        }
    }, [messages, memberId, scrollToBottom, markSessionReadUpTo]);

    useEffect(() => {
        if (!sessionId || messages.length === 0 || !isAtBottom) {
            return;
        }

        const serverIds = messages.filter((m) => m.id > 0).map((m) => m.id);
        if (serverIds.length === 0) {
            return;
        }

        markSessionReadUpTo(Math.max(...serverIds));
    }, [sessionId, messages, isAtBottom, markSessionReadUpTo]);

    useEffect(() => {
        if (!wsConnected || !sessionId) {
            return;
        }

        const pending = pendingReadMaxIdRef.current;
        if (pending > lastMarkedReadIdRef.current) {
            markSessionReadUpTo(pending);
        }
    }, [markSessionReadUpTo, sessionId, wsConnected]);

    return {
        isAtBottom,
        unreadBelowCount,
        scrollToSentMessage,
        handleJumpToBottom,
        markSessionReadUpTo,
        resetScrollState,
        isAtBottomRef,
    };
}
