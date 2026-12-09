import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { applyBrutalShellChrome, BRUTAL_ROUTE_BG } from '@/features/stranger/helpers/brutalTheme';
import { chatThreadPath, routes } from '@/platform/api/endpoints';
import { blockUser, openDeletedPartnerProfile, openProfile, openReportModal, unblockUser } from '@/features/stranger/controllers/profileController';
import { IconBellOff, IconBlock, IconChevronDown, IconChevronLeft, IconClose, IconFlag, IconThumbsUp, IconMenu, IconProfile, IconTrash } from '@/components/ui/AppIcon';
import { MatchedViaLikeBadge } from '@/features/chat/components/MatchedViaLikeBadge';
import { BackLayerProvider, useRegisterBackLayer } from '@/platform/telegram/useTelegramBackLayers';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { BrutalExpandSearch } from '@/features/chat/components/BrutalExpandSearch';
import { findMessageSearchMatches } from '@/features/chat/lib/messageSearch';
import {
    deleteChat,
    deleteFailedMessage,
    deleteMessageForEveryone,
    editMessageForEveryone,
    loadOlderMessages,
    markSessionReadUpTo,
    openSession,
    replayPendingOutbox,
    replayPendingRead,
    refreshMessageMediaUrl,
    retryFailedMessage,
    sendMediaMessage,
    sendText,
    removeReaction,
    syncEntryWindow,
    toggleMute,
    toggleReaction,
    unmatchChat,
} from './controllers/chatController';
import {
    ensureRealtime,
    subscribeSession,
    unsubscribeSession,
    whisperTyping,
} from './controllers/realtimeController';
import { useTimedMediaViewer } from './hooks/useTimedMediaViewer';
import { useChatMediaUrlHydration } from './hooks/useChatMediaUrlHydration';
import { useChatPresence } from './hooks/useChatPresence';
import { ChatConfirmSheet } from './components/ChatConfirmSheet';
import { Composer } from './components/Composer';
import { DirectChatAcceptBar } from './components/direct-chat/DirectChatAcceptBar';
import { DirectMessageResendBar } from './components/direct-chat/DirectMessageResendBar';
import { MessageList, type MessageListHandle } from './components/MessageList';
import { useScrollToBottomOnKeyboard } from './hooks/useScrollToBottomOnKeyboard';
import { resolvePartnerAvatar } from './lib/avatar';
import {
    canComposeInSession,
    showDirectChatAcceptPrompt,
    showDirectChatResendCta,
} from './lib/directChatGate';
import { formatPartnerStatusLine } from './lib/presence';
import { positionOverflowMenu, type OverflowMenuAnchor } from './lib/overflowMenu';
import { useChatStore } from './state/chatStore';
import { formatDuration } from './lib/format';
import { isPartnerAccountDeleted, PARTNER_DELETED_MESSAGE } from '@/platform/errors/partnerDeleted';
import type { ChatMessage } from './types';

// Stable reference for "no messages yet" — returning a fresh `[]` from the
// selector makes useSyncExternalStore think the snapshot changed every render
// (the "getSnapshot should be cached" infinite loop).
const EMPTY_MESSAGES: ChatMessage[] = [];

function ChatThreadBackLayers({
    menuOpen,
    onCloseMenu,
    timedActive,
    onCloseTimed,
    editDeleteConfirm,
    onCloseEditDeleteConfirm,
    deleteConfirmOpen,
    onCloseDeleteConfirm,
    blockConfirmOpen,
    onCloseBlockConfirm,
    unmatchConfirmOpen,
    onCloseUnmatchConfirm,
    searchOpen,
    onCloseSearch,
}: {
    menuOpen: boolean;
    onCloseMenu: () => void;
    timedActive: boolean;
    onCloseTimed: () => void;
    editDeleteConfirm: boolean;
    onCloseEditDeleteConfirm: () => void;
    deleteConfirmOpen: boolean;
    onCloseDeleteConfirm: () => void;
    blockConfirmOpen: boolean;
    onCloseBlockConfirm: () => void;
    unmatchConfirmOpen: boolean;
    onCloseUnmatchConfirm: () => void;
    searchOpen: boolean;
    onCloseSearch: () => void;
}) {
    useRegisterBackLayer(menuOpen, onCloseMenu);
    useRegisterBackLayer(timedActive, onCloseTimed);
    useRegisterBackLayer(editDeleteConfirm, onCloseEditDeleteConfirm);
    useRegisterBackLayer(deleteConfirmOpen, onCloseDeleteConfirm);
    useRegisterBackLayer(blockConfirmOpen, onCloseBlockConfirm);
    useRegisterBackLayer(unmatchConfirmOpen, onCloseUnmatchConfirm);
    useRegisterBackLayer(searchOpen, onCloseSearch);
    return null;
}

export function ChatThreadPage({ mode = 'default' }: { mode?: 'default' | 'support' }) {
    const params = useParams<{ sessionId: string }>();
    const sessionId = Number(params.sessionId);
    const sessionIdValid = Number.isFinite(sessionId) && sessionId > 0;
    const navigate = useNavigate();

    const messages = useChatStore((s) => s.messages[sessionId] ?? EMPTY_MESSAGES);
    const session = useChatStore((s) => s.sessions[sessionId]);
    const mergeMediaUrls = useChatStore((s) => s.mergeMediaUrls);
    const connection = useChatStore((s) => s.connection);
    const hasEverConnected = useChatStore((s) => s.hasEverConnected);
    const realtimeStartFailed = useChatStore((s) => s.realtimeStartFailed);
    const currentUserId = useChatStore((s) => s.currentUserId);
    const isTyping = useChatStore((s) => Boolean(s.typingBySession[sessionId]));
    const entrySyncing = useChatStore((s) => Boolean(s.entrySyncing[sessionId]));
    const isMuted = useChatStore((s) =>
        Boolean(s.inbox.find((row) => row.session_id === sessionId)?.is_muted),
    );
    const partnerPresence = useChatStore((s) => {
        const id = s.sessions[sessionId]?.partner?.id;
        if (!id) {
            return s.sessions[sessionId]?.partner?.presence;
        }
        return s.presenceByUserId[id] ?? s.sessions[sessionId]?.partner?.presence;
    });
    const [replyTo, setReplyTo] = useState<ChatMessage | null>(null);
    const [editingMessage, setEditingMessage] = useState<ChatMessage | null>(null);
    const [editDeleteConfirm, setEditDeleteConfirm] = useState(false);
    const [menuOpen, setMenuOpen] = useState(false);
    const [menuAnchor, setMenuAnchor] = useState<OverflowMenuAnchor | null>(null);
    const [blockBusy, setBlockBusy] = useState(false);
    const [muteBusy, setMuteBusy] = useState(false);
    const [deleteConfirmOpen, setDeleteConfirmOpen] = useState(false);
    const [deleteForBoth, setDeleteForBoth] = useState(false);
    const [blockConfirmOpen, setBlockConfirmOpen] = useState(false);
    const [unmatchConfirmOpen, setUnmatchConfirmOpen] = useState(false);
    const [unmatchBusy, setUnmatchBusy] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const [activeMatchIndex, setActiveMatchIndex] = useState(0);
    const timed = useTimedMediaViewer();
    const lastMarkedReadIdRef = useRef(0);
    const pendingReadMaxIdRef = useRef(0);
    const readCoalesceTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const messageListRef = useRef<MessageListHandle>(null);
    const chatFooterRef = useRef<HTMLDivElement>(null);
    const [atBottom, setAtBottom] = useState(true);
    const atBottomRef = useRef(true);
    const [initialUnreadSnapshot, setInitialUnreadSnapshot] = useState(0);

    const scrollMessagesToBottom = useCallback((behavior: ScrollBehavior = 'smooth') => {
        messageListRef.current?.scrollToBottom(behavior);
    }, []);

    const handleAtBottomChange = useCallback((next: boolean) => {
        atBottomRef.current = next;
        setAtBottom(next);
    }, []);

    const queueMarkSessionReadUpTo = useCallback(
        (messageId: number) => {
            if (messageId <= lastMarkedReadIdRef.current) {
                return;
            }

            pendingReadMaxIdRef.current = Math.max(pendingReadMaxIdRef.current, messageId);

            if (readCoalesceTimerRef.current) {
                clearTimeout(readCoalesceTimerRef.current);
            }

            readCoalesceTimerRef.current = setTimeout(() => {
                readCoalesceTimerRef.current = null;

                void (async () => {
                    const targetId = pendingReadMaxIdRef.current;
                    pendingReadMaxIdRef.current = 0;

                    if (targetId <= lastMarkedReadIdRef.current) {
                        return;
                    }

                    const rollbackId = lastMarkedReadIdRef.current;
                    lastMarkedReadIdRef.current = targetId;

                    const ok = await markSessionReadUpTo(sessionId, targetId);
                    if (!ok) {
                        lastMarkedReadIdRef.current = rollbackId;
                        pendingReadMaxIdRef.current = Math.max(pendingReadMaxIdRef.current, targetId);
                    }
                })();
            }, 300);
        },
        [sessionId],
    );

    const handleJumpToBottom = useCallback(() => {
        scrollMessagesToBottom('smooth');
        handleAtBottomChange(true);
        if (messages.length === 0) {
            return;
        }
        const serverIds = messages.filter((m) => m.id != null && m.id > 0).map((m) => m.id as number);
        if (serverIds.length > 0) {
            queueMarkSessionReadUpTo(Math.max(...serverIds));
        }
    }, [messages, queueMarkSessionReadUpTo, scrollMessagesToBottom, handleAtBottomChange]);
    const { onComposerFocus } = useScrollToBottomOnKeyboard(scrollMessagesToBottom);

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        const apply = () => applyBrutalShellChrome(BRUTAL_ROUTE_BG.thread, wa);
        apply();
        wa.onEvent?.('themeChanged', apply);
        return () => {
            wa.offEvent?.('themeChanged', apply);
        };
    }, []);

    // Snapshot unread count for thread UI; clear inbox badge immediately (Telegram-style UX).
    useEffect(() => {
        if (!sessionIdValid) {
            return;
        }
        setReplyTo(null);
        setEditingMessage(null);
        setEditDeleteConfirm(false);
        const inboxRow = useChatStore.getState().inbox.find((row) => row.session_id === sessionId);
        const unread = inboxRow?.unread_count ?? 0;
        setInitialUnreadSnapshot(unread);
        handleAtBottomChange(true);
        if (unread > 0) {
            useChatStore.getState().clearInboxUnread(sessionId);
        }
    }, [sessionId, sessionIdValid, handleAtBottomChange]);

    const isSessionActive = session?.status !== 'Ended';
    const isUnmatched = Boolean(session?.unmatched);

    const mergeSessionMediaUrls = useCallback(
        (urlMap: Record<string, { media_url?: string | null; thumbnail_url?: string | null }>) => {
            mergeMediaUrls(sessionId, urlMap);
        },
        [mergeMediaUrls, sessionId],
    );

    useChatMediaUrlHydration(
        sessionId,
        messages,
        mergeSessionMediaUrls,
        isSessionActive,
    );

    useChatPresence(sessionId, sessionIdValid && mode === 'default');

    useEffect(() => {
        if (!sessionIdValid) {
            navigate(mode === 'support' ? routes.strangerChat : routes.chatInbox, { replace: true });
        }
    }, [sessionIdValid, navigate, mode]);

    useEffect(() => {
        if (!sessionIdValid) {
            return;
        }
        void openSession(sessionId);
        void ensureRealtime({
            onConnected: () => {
                subscribeSession(sessionId);
                void syncEntryWindow(sessionId).then(() => {
                    replayPendingOutbox(sessionId);
                    replayPendingRead(sessionId);
                });
            },
        }).then((ok) => {
            if (ok) {
                subscribeSession(sessionId);
                replayPendingOutbox(sessionId);
                replayPendingRead(sessionId);
            }
        });
        return () => {
            whisperTyping(sessionId, false);
            unsubscribeSession(sessionId);
        };
    }, [sessionId, sessionIdValid]);

    // One-shot entry sync after reconnect (WS-SPA; no continuous REST poll).
    useEffect(() => {
        if (!sessionIdValid || connection !== 'connected') {
            return;
        }
        void syncEntryWindow(sessionId).then(() => {
            replayPendingOutbox(sessionId);
            replayPendingRead(sessionId);
        });
    }, [connection, sessionId, sessionIdValid]);

    // Reset read cursor when switching threads.
    useEffect(() => {
        lastMarkedReadIdRef.current = 0;
        pendingReadMaxIdRef.current = 0;
        if (readCoalesceTimerRef.current) {
            clearTimeout(readCoalesceTimerRef.current);
            readCoalesceTimerRef.current = null;
        }
    }, [sessionId]);

    // Mark read when at bottom and server messages are loaded (Core useChatScrollManager pattern).
    useEffect(() => {
        if (!sessionIdValid || messages.length === 0 || !atBottom) {
            return;
        }

        const serverIds = messages.filter((m) => m.id != null && m.id > 0).map((m) => m.id as number);
        if (serverIds.length === 0) {
            return;
        }

        queueMarkSessionReadUpTo(Math.max(...serverIds));
    }, [atBottom, messages, queueMarkSessionReadUpTo, sessionIdValid]);

    // Retry pending read after reconnect.
    useEffect(() => {
        if (!sessionIdValid || connection !== 'connected') {
            return;
        }

        const pending = pendingReadMaxIdRef.current;
        if (pending > lastMarkedReadIdRef.current) {
            queueMarkSessionReadUpTo(pending);
        }
        replayPendingRead(sessionId);
    }, [connection, queueMarkSessionReadUpTo, sessionId, sessionIdValid]);

    const blockStatus = session?.block_status;
    const isBlockedByMe = Boolean(blockStatus?.is_blocked_by_me);
    const isBlockedByThem = Boolean(blockStatus?.is_blocked_by_them);
    const chatBlocked = isBlockedByMe || isBlockedByThem;
    const partnerDeleted = isPartnerAccountDeleted(session?.partner?.account_status);
    const showAcceptPrompt = mode !== 'support' && showDirectChatAcceptPrompt(session);
    const showResendCta = mode !== 'support' && showDirectChatResendCta(session);
    const gateComposeOk = canComposeInSession(session);
    const composerDisabled =
        !isSessionActive
        || isUnmatched
        || chatBlocked
        || partnerDeleted
        || (session?.direct_chat_gate != null && !gateComposeOk);
    const canUnmatch = mode !== 'support' && !partnerDeleted && !isUnmatched && isSessionActive && gateComposeOk;
    const reportModalOpen = useStrangerStore((s) => s.reportModalOpen);

    useEffect(() => {
        if (!sessionIdValid) {
            return undefined;
        }

        const footer = chatFooterRef.current;
        if (!footer) {
            return undefined;
        }

        const syncFooterHeight = () => {
            document.documentElement.style.setProperty(
                '--chat-footer-height',
                `${footer.getBoundingClientRect().height}px`,
            );
            // Keep latest messages clear of a growing composer (up to 4 lines).
            if (atBottomRef.current) {
                scrollMessagesToBottom('auto');
            }
        };

        syncFooterHeight();
        const observer = new ResizeObserver(syncFooterHeight);
        observer.observe(footer);

        return () => {
            observer.disconnect();
            document.documentElement.style.removeProperty('--chat-footer-height');
        };
    }, [sessionIdValid, chatBlocked, isSessionActive, replyTo, messages.length, showAcceptPrompt, showResendCta, scrollMessagesToBottom]);

    if (!sessionIdValid) {
        return null;
    }

    const partner = session?.partner;
    const partnerName = mode === 'support' ? 'پشتیبانی' : partner?.display_name || 'ناشناس';
    const avatar = mode === 'support' ? resolvePartnerAvatar({ display_name: 'پشتیبانی' }) : resolvePartnerAvatar(partner);

    const openPartnerProfile = () => {
        const partnerId = partner?.id;
        if (!partnerId) {
            return;
        }
        useStrangerStore.getState().setProfileReturnRoute(chatThreadPath(sessionId));
        if (partnerDeleted) {
            openDeletedPartnerProfile(partner);
            navigate(routes.strangerChat);
            return;
        }
        void openProfile(partnerId).catch(() => {
            useStrangerStore.getState().showToast('خطا در بارگذاری پروفایل', 'error');
        });
        navigate(routes.strangerChat);
    };

    const goBackToInbox = useCallback(() => {
        navigate(mode === 'support' ? routes.strangerChat : routes.chatInbox);
    }, [navigate, mode]);

    const closeMenu = useCallback(() => {
        setMenuOpen(false);
        setMenuAnchor(null);
    }, []);

    const openMenu = (e: React.MouseEvent<HTMLButtonElement>) => {
        setMenuAnchor(positionOverflowMenu(e.currentTarget.getBoundingClientRect()));
        setMenuOpen(true);
    };

    const closeDeleteConfirm = useCallback(() => {
        setDeleteConfirmOpen(false);
        setDeleteForBoth(false);
    }, []);

    const closeBlockConfirm = useCallback(() => {
        setBlockConfirmOpen(false);
    }, []);

    const closeUnmatchConfirm = useCallback(() => {
        if (unmatchBusy) {
            return;
        }
        setUnmatchConfirmOpen(false);
    }, [unmatchBusy]);

    const handleConfirmUnmatch = () => {
        if (!sessionIdValid || unmatchBusy) {
            return;
        }
        setUnmatchBusy(true);
        void unmatchChat(sessionId)
            .catch(() => {
                /* toast handled in unmatchChat */
            })
            .finally(() => {
                setUnmatchBusy(false);
                setUnmatchConfirmOpen(false);
            });
    };

    const runBlockAction = (partnerId: number, block: boolean) => {
        if (blockBusy) {
            return;
        }

        setBlockBusy(true);
        const action = block ? blockUser(partnerId) : unblockUser(partnerId);
        action
            .catch(() => {
                useStrangerStore.getState().showToast('عملیات مسدودیت ناموفق بود.', 'error');
            })
            .finally(() => {
                setBlockBusy(false);
                closeMenu();
                setBlockConfirmOpen(false);
            });
    };

    const handleBlockMenuClick = () => {
        const partnerId = partner?.id;
        if (!partnerId || blockBusy) {
            return;
        }

        if (isBlockedByMe) {
            runBlockAction(partnerId, false);
            return;
        }

        closeMenu();
        setBlockConfirmOpen(true);
    };

    const handleMuteToggle = () => {
        if (!sessionIdValid || muteBusy) {
            return;
        }

        setMuteBusy(true);
        void toggleMute(sessionId, isMuted).finally(() => {
            setMuteBusy(false);
            closeMenu();
        });
    };

    const handleConfirmDelete = () => {
        const forBoth = deleteForBoth;
        closeDeleteConfirm();
        closeMenu();
        deleteChat(sessionId, forBoth);
    };

    const showUnavailableBanner = realtimeStartFailed && !hasEverConnected;
    const statusLine =
        mode === 'support'
            ? null
            : formatPartnerStatusLine({
                  connection,
                  hasEverConnected,
                  realtimeStartFailed,
                  entrySyncing,
                  isTyping,
                  presence: partnerPresence,
              });

    const closeSearch = useCallback(() => {
        setSearchOpen(false);
        setSearchQuery('');
        setActiveMatchIndex(0);
    }, []);

    const searchMatchIds = useMemo(
        () => (searchOpen ? findMessageSearchMatches(messages, searchQuery) : []),
        [messages, searchOpen, searchQuery],
    );

    const searchHitIdSet = useMemo(() => new Set(searchMatchIds), [searchMatchIds]);

    const searchQueryKey = searchQuery.trim();

    useEffect(() => {
        if (!searchOpen || !searchQueryKey) {
            setActiveMatchIndex(0);
            return;
        }
        if (searchMatchIds.length === 0) {
            setActiveMatchIndex(0);
            return;
        }
        // Start on the newest match (Telegram-like).
        setActiveMatchIndex(searchMatchIds.length - 1);
    }, [searchOpen, searchQueryKey, searchMatchIds.length]);

    const activeSearchMessageId =
        searchMatchIds.length > 0 ? (searchMatchIds[activeMatchIndex] ?? null) : null;

    useEffect(() => {
        if (!searchOpen || activeSearchMessageId == null) {
            return;
        }
        const timer = window.setTimeout(() => {
            messageListRef.current?.scrollToMessage(activeSearchMessageId, 'smooth');
        }, 40);
        return () => window.clearTimeout(timer);
    }, [searchOpen, activeSearchMessageId]);

    const goToOlderMatch = () => {
        if (searchMatchIds.length === 0) {
            return;
        }
        setActiveMatchIndex((idx) => Math.max(0, idx - 1));
    };

    const goToNewerMatch = () => {
        if (searchMatchIds.length === 0) {
            return;
        }
        setActiveMatchIndex((idx) => Math.min(searchMatchIds.length - 1, idx + 1));
    };

    const searchNavLabel =
        !searchQueryKey
            ? ''
            : searchMatchIds.length === 0
                ? 'نتیجه‌ای پیدا نشد'
                : `${(activeMatchIndex + 1).toLocaleString('fa-IR')} از ${searchMatchIds.length.toLocaleString('fa-IR')}`;

    return (
        <BackLayerProvider fallbackVisible onFallbackBack={goBackToInbox}>
            <ChatThreadBackLayers
                menuOpen={menuOpen}
                onCloseMenu={closeMenu}
                timedActive={Boolean(timed.activeMessage)}
                onCloseTimed={timed.close}
                editDeleteConfirm={editDeleteConfirm}
                onCloseEditDeleteConfirm={() => setEditDeleteConfirm(false)}
                deleteConfirmOpen={deleteConfirmOpen}
                onCloseDeleteConfirm={closeDeleteConfirm}
                blockConfirmOpen={blockConfirmOpen}
                onCloseBlockConfirm={closeBlockConfirm}
                unmatchConfirmOpen={unmatchConfirmOpen}
                onCloseUnmatchConfirm={closeUnmatchConfirm}
                searchOpen={searchOpen}
                onCloseSearch={closeSearch}
            />
            <div className="chat-screen chat-screen--brutal">
            <header className={`chat-header chat-header--brutal${searchOpen ? ' is-searching' : ''}`}>
                <button
                    type="button"
                    className="chat-header__icon-btn"
                    aria-label="بازگشت"
                    onClick={goBackToInbox}
                >
                    <IconChevronLeft width={22} height={22} />
                </button>
                <button
                    type="button"
                    className="chat-header__peer"
                    onClick={mode === 'support' ? () => undefined : openPartnerProfile}
                >
                    <img className="chat-header__avatar" src={avatar} alt={partnerName} />
                    <div className="chat-header__meta">
                        <span className="chat-header__name">
                            <span className="chat-header__name-text">{partnerName}</span>
                            {session?.matched_via_like ? <MatchedViaLikeBadge size={15} /> : null}
                        </span>
                        {statusLine ? (
                            <span className={`chat-header__status${statusLine.online ? ' is-online' : ''}`}>
                                {statusLine.text}
                            </span>
                        ) : null}
                    </div>
                </button>
                <div className="chat-header__actions">
                    <BrutalExpandSearch
                        open={searchOpen}
                        value={searchQuery}
                        onOpen={() => setSearchOpen(true)}
                        onClose={closeSearch}
                        onChange={setSearchQuery}
                        placeholder="جستجوی پیام…"
                        expandToward="end"
                        openAriaLabel="جستجوی پیام"
                        closeAriaLabel="بستن جستجو"
                        inputAriaLabel="جستجوی پیام"
                    />
                    <button
                        type="button"
                        className="chat-header__icon-btn chat-header__icon-btn--accent"
                        aria-label="گزینه‌های بیشتر"
                        onClick={partner?.id && mode !== 'support' ? openMenu : undefined}
                        disabled={!partner?.id || mode === 'support'}
                    >
                        <IconMenu />
                    </button>
                </div>
            </header>

            {searchOpen && searchQueryKey ? (
                <div className="chat-search-nav" role="status" aria-live="polite">
                    <p className="chat-search-nav__count">{searchNavLabel}</p>
                    <div className="chat-search-nav__actions">
                        <button
                            type="button"
                            className="chat-search-nav__btn chat-search-nav__btn--up"
                            aria-label="نتیجه قبلی"
                            disabled={searchMatchIds.length === 0 || activeMatchIndex <= 0}
                            onClick={goToOlderMatch}
                        >
                            <IconChevronDown width={18} height={18} />
                        </button>
                        <button
                            type="button"
                            className="chat-search-nav__btn chat-search-nav__btn--down"
                            aria-label="نتیجه بعدی"
                            disabled={
                                searchMatchIds.length === 0
                                || activeMatchIndex >= searchMatchIds.length - 1
                            }
                            onClick={goToNewerMatch}
                        >
                            <IconChevronDown width={18} height={18} />
                        </button>
                    </div>
                </div>
            ) : null}

            {menuOpen && menuAnchor && !deleteConfirmOpen && !blockConfirmOpen && !unmatchConfirmOpen && !reportModalOpen ? (
                <div
                    className="chat-overflow-menu"
                    onClick={() => !blockBusy && !muteBusy && closeMenu()}
                >
                    <div
                        className="chat-overflow-menu__panel"
                        style={{ top: menuAnchor.top, left: menuAnchor.left }}
                        onClick={(e) => e.stopPropagation()}
                    >
                        <button
                            type="button"
                            className="chat-overflow-menu__item"
                            onClick={() => {
                                closeMenu();
                                openPartnerProfile();
                            }}
                            disabled={muteBusy || blockBusy}
                        >
                            <IconProfile className="chat-overflow-menu__item-icon" width={20} height={20} />
                            <span>مشاهده پروفایل</span>
                        </button>
                        <button
                            type="button"
                            className="chat-overflow-menu__item"
                            onClick={() => void handleMuteToggle()}
                            disabled={muteBusy || blockBusy}
                        >
                            {muteBusy ? (
                                'در حال انجام…'
                            ) : (
                                <>
                                    <IconBellOff className="chat-overflow-menu__item-icon" width={20} height={20} />
                                    <span>{isMuted ? 'فعال‌سازی اعلان' : 'بی‌صدا کردن'}</span>
                                </>
                            )}
                        </button>
                        {!isBlockedByThem ? (
                            <button
                                type="button"
                                className="chat-overflow-menu__item"
                                onClick={() => void handleBlockMenuClick()}
                                disabled={blockBusy || muteBusy}
                            >
                                {blockBusy ? (
                                    'در حال انجام…'
                                ) : (
                                    <>
                                        <IconBlock className="chat-overflow-menu__item-icon" width={20} height={20} />
                                        <span>{isBlockedByMe ? 'رفع مسدودیت' : 'مسدود کردن کاربر'}</span>
                                    </>
                                )}
                            </button>
                        ) : null}
                        {partner?.id && !partnerDeleted && mode !== 'support' ? (
                            <button
                                type="button"
                                className="chat-overflow-menu__item"
                                onClick={() => {
                                    closeMenu();
                                    openReportModal({
                                        userId: partner.id as number,
                                        displayName: partner.display_name || 'کاربر',
                                    });
                                }}
                                disabled={muteBusy || blockBusy || unmatchBusy}
                            >
                                <IconFlag className="chat-overflow-menu__item-icon" width={20} height={20} />
                                <span>گزارش کاربر</span>
                            </button>
                        ) : null}
                        {canUnmatch ? (
                            <button
                                type="button"
                                className="chat-overflow-menu__item is-danger"
                                onClick={() => {
                                    closeMenu();
                                    setUnmatchConfirmOpen(true);
                                }}
                                disabled={muteBusy || blockBusy || unmatchBusy}
                            >
                                <IconThumbsUp className="chat-overflow-menu__item-icon" width={20} height={20} />
                                <span>آن‌مچ</span>
                            </button>
                        ) : null}
                        <button
                            type="button"
                            className="chat-overflow-menu__item is-danger"
                            onClick={() => {
                                setDeleteForBoth(false);
                                setDeleteConfirmOpen(true);
                                closeMenu();
                            }}
                            disabled={muteBusy || blockBusy || unmatchBusy}
                        >
                            <IconTrash className="chat-overflow-menu__item-icon" width={20} height={20} />
                            <span>حذف گفتگو</span>
                        </button>
                    </div>
                </div>
            ) : null}

            {deleteConfirmOpen ? (
                <ChatConfirmSheet
                    title="حذف گفتگو"
                    subtitle="این گفتگو از اینباکس شما حذف می‌شود. پیام‌های قبلی بعداً برای شما دیده نمی‌شوند."
                    confirmLabel="حذف"
                    icon={<IconTrash width={22} height={22} />}
                    onCancel={closeDeleteConfirm}
                    onConfirm={handleConfirmDelete}
                >
                    <div className="chat-delete-modal__option">
                        <div className="chat-delete-modal__option-copy">
                            <p className="chat-delete-modal__option-title">
                                حذف برای <strong>{partnerName}</strong> هم
                            </p>
                            <p className="chat-delete-modal__option-hint">
                                گفتگو از اینباکس طرف مقابل هم پاک می‌شود
                            </p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            aria-checked={deleteForBoth}
                            aria-label={`حذف برای ${partnerName} هم`}
                            className={`search-switch${deleteForBoth ? ' search-switch--on' : ''}`}
                            onClick={() => setDeleteForBoth((v) => !v)}
                        >
                            <span className="search-switch__knob" />
                        </button>
                    </div>
                </ChatConfirmSheet>
            ) : null}

            {blockConfirmOpen && partner?.id ? (
                <ChatConfirmSheet
                    title="مسدود کردن کاربر"
                    subtitle={`${partnerName} دیگر نمی‌تواند به شما پیام بدهد و گفتگو برای شما قفل می‌شود.`}
                    confirmLabel={blockBusy ? 'در حال انجام…' : 'مسدود کردن'}
                    icon={<IconBlock width={22} height={22} />}
                    danger={false}
                    confirmDisabled={blockBusy}
                    onCancel={closeBlockConfirm}
                    onConfirm={() => {
                        if (partner.id) {
                            runBlockAction(partner.id, true);
                        }
                    }}
                />
            ) : null}

            {unmatchConfirmOpen ? (
                <ChatConfirmSheet
                    title="آن‌مچ کردن"
                    subtitle={`${partnerName} مسدود می‌شود، همه گفتگوهای مشترک پایان می‌یابد و این گفتگو از اینباکس شما حذف می‌شود. این کار برگشت‌پذیر نیست.`}
                    confirmLabel={unmatchBusy ? 'در حال انجام…' : 'آن‌مچ'}
                    icon={<IconThumbsUp width={22} height={22} />}
                    confirmDisabled={unmatchBusy}
                    onCancel={closeUnmatchConfirm}
                    onConfirm={handleConfirmUnmatch}
                />
            ) : null}

            {editDeleteConfirm ? (
                <div className="chat-action-sheet" onClick={() => setEditDeleteConfirm(false)}>
                    <div className="chat-action-sheet__panel" onClick={(e) => e.stopPropagation()}>
                        <p className="chat-action-sheet__title">حذف پیام؟</p>
                        <p className="chat-action-sheet__subtitle">
                            متن خالی قابل ذخیره نیست. می‌خواهید این پیام برای همه حذف شود؟
                        </p>
                        <button
                            type="button"
                            className="chat-action-sheet__item is-danger"
                            onClick={() => {
                                const target = editingMessage;
                                setEditDeleteConfirm(false);
                                setEditingMessage(null);
                                if (target) {
                                    void deleteMessageForEveryone(sessionId, target);
                                }
                            }}
                        >
                            <IconTrash className="chat-action-sheet__item-icon" width={20} height={20} />
                            <span>حذف برای همه</span>
                        </button>
                        <button
                            type="button"
                            className="chat-action-sheet__item"
                            onClick={() => setEditDeleteConfirm(false)}
                        >
                            <IconClose className="chat-action-sheet__item-icon" width={20} height={20} />
                            <span>انصراف</span>
                        </button>
                    </div>
                </div>
            ) : null}

            {showUnavailableBanner ? (
                <div className="chat-conn-banner">
                    در حال حاضر سرویس گفتگوی زنده در دسترس نیست — پیام‌ها با تأخیر کوتاه به‌روزرسانی می‌شوند.
                </div>
            ) : null}

            <MessageList
                ref={messageListRef}
                messages={messages}
                currentUserId={currentUserId}
                sessionKey={sessionId}
                initialUnreadCount={initialUnreadSnapshot}
                onAtBottomChange={handleAtBottomChange}
                onReact={(m, emoji) => void toggleReaction(sessionId, m, emoji)}
                onRemoveReaction={(m) => void removeReaction(sessionId, m)}
                onReply={(m) => {
                    setEditingMessage(null);
                    setReplyTo(m);
                }}
                onEdit={(m) => {
                    setReplyTo(null);
                    setEditingMessage(m);
                }}
                onOpenTimed={(m) => timed.open(m)}
                onLoadOlder={() => void loadOlderMessages(sessionId)}
                onMediaLoadError={(m) => {
                    if (m.id != null && m.id > 0) {
                        void refreshMessageMediaUrl(sessionId, m.id);
                    }
                }}
                onRetryFailed={(m) => void retryFailedMessage(sessionId, m)}
                onDeleteFailed={(m) => void deleteFailedMessage(sessionId, m)}
                onDeleteForEveryone={(m) => void deleteMessageForEveryone(sessionId, m)}
                onJumpToBottom={handleJumpToBottom}
                searchQuery={searchOpen ? searchQuery : ''}
                activeSearchMessageId={activeSearchMessageId}
                searchHitIds={searchHitIdSet}
            />

            <div className="chat-footer" ref={chatFooterRef}>
                {!isSessionActive ? (
                    <div className="chat-ended-banner">این گفتگو پایان یافته است.</div>
                ) : null}

                {chatBlocked ? (
                    <div className="chat-blocked-banner">
                        {isBlockedByThem
                            ? 'این کاربر شما را مسدود کرده است و امکان ارسال پیام وجود ندارد.'
                            : 'شما این کاربر را مسدود کرده‌اید و امکان ارسال پیام وجود ندارد.'}
                    </div>
                ) : partnerDeleted ? (
                    <div className="chat-blocked-banner">{PARTNER_DELETED_MESSAGE}</div>
                ) : showAcceptPrompt ? (
                    <DirectChatAcceptBar sessionId={sessionId} partnerName={partnerName} />
                ) : showResendCta ? (
                    <DirectMessageResendBar
                        sessionId={sessionId}
                        partnerName={partnerName}
                        partnerVerified={Boolean(partner?.is_verified)}
                        onSent={() => scrollMessagesToBottom('smooth')}
                    />
                ) : (
                    <Composer
                        sessionId={sessionId}
                        replyTo={replyTo}
                        editingMessage={editingMessage}
                        showOpeners={!messages.some((m) => m.content_type !== 'System') && !editingMessage}
                        disabled={composerDisabled}
                        onCancelReply={() => setReplyTo(null)}
                        onCancelEdit={() => setEditingMessage(null)}
                        onFocus={onComposerFocus}
                        onTypingChange={(typing) => whisperTyping(sessionId, typing)}
                        onSendText={(body) => {
                            void sendText(sessionId, body, replyTo);
                            setReplyTo(null);
                            scrollMessagesToBottom('smooth');
                        }}
                        onEditText={(body) => {
                            if (!editingMessage) {
                                return;
                            }
                            void editMessageForEveryone(sessionId, editingMessage, body);
                            setEditingMessage(null);
                        }}
                        onEditEmpty={() => setEditDeleteConfirm(true)}
                        onSendMedia={(args) => {
                            void sendMediaMessage({
                                sessionId,
                                file: args.file,
                                mediaKind: args.kind,
                                caption: args.caption,
                                replyParent: replyTo,
                                mediaViewMode: args.mediaViewMode,
                                mediaViewDurationSeconds: args.mediaViewDurationSeconds,
                            });
                            setReplyTo(null);
                            setEditingMessage(null);
                            scrollMessagesToBottom('smooth');
                        }}
                    />
                )}
            </div>

            {timed.activeMessage ? (
                <div className="chat-timed-overlay" onClick={() => timed.close()}>
                    {timed.loading || !timed.activeMessage.media_url ? (
                        <div className="chat-timed-overlay__loading">در حال باز کردن…</div>
                    ) : timed.activeMessage.media_kind === 'Video' ? (
                        <video src={timed.activeMessage.media_url} autoPlay controls />
                    ) : (
                        <img src={timed.activeMessage.media_url} alt="timed media" />
                    )}
                    {!timed.loading && timed.activeMessage.media_url ? (
                        <div className="chat-timed-overlay__countdown">{formatDuration(timed.remaining)}</div>
                    ) : null}
                </div>
            ) : null}
            </div>
        </BackLayerProvider>
    );
}
