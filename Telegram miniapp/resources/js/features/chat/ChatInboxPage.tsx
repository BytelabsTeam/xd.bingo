import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
    IconBellOff,
    IconBlock,
    IconFlag,
    IconPin,
    IconTrash,
} from '@/components/ui/AppIcon';
import { BottomNav } from '@/components/ui/BottomNav';
import { BrutalExpandSearch } from '@/features/chat/components/BrutalExpandSearch';
import { ChatConfirmSheet } from '@/features/chat/components/ChatConfirmSheet';
import { MatchedViaLikeBadge } from '@/features/chat/components/MatchedViaLikeBadge';
import { LikeNotificationToast } from '@/features/stranger/components/LikeNotificationToast';
import { switchBottomTab } from '@/features/stranger/controllers/navigationController';
import { blockUser, openReportModal, unblockUser } from '@/features/stranger/controllers/profileController';
import { applyBrutalShellChrome, BRUTAL_ROUTE_BG } from '@/features/stranger/helpers/brutalTheme';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { chatThreadPath, routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import { isPartnerAccountDeleted } from '@/platform/errors/partnerDeleted';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { useTelegramBackButton } from '@/platform/telegram/useTelegramBackButton';
import { InboxPartnerAvatar } from './components/InboxPartnerAvatar';
import { ChatTicks } from './components/MessageBubble';
import { deleteChat, ensureCurrentUserId, loadInbox, toggleMute, togglePin } from './controllers/chatController';
import { ensureRealtime } from './controllers/realtimeController';
import { resolveInboxHubSyncing, resolveInboxHeaderTitle } from './lib/connectionStatus';
import { formatRelativeShort } from './lib/format';
import { renderTwemojiText } from './lib/twemoji';
import { positionOverflowMenu, type OverflowMenuAnchor } from './lib/overflowMenu';
import { useChatStore } from './state/chatStore';
import type { ChatInboxItem } from './types';

function resolveInboxMenuAnchor(sessionId: number, e?: React.MouseEvent | React.KeyboardEvent): OverflowMenuAnchor {
    let rect: DOMRect | null = null;
    const current = e?.currentTarget;
    if (current instanceof HTMLElement) {
        rect = current.getBoundingClientRect();
    }
    if (!rect) {
        const row = document.querySelector(`[data-session-id="${sessionId}"]`);
        if (row instanceof HTMLElement) {
            rect = row.getBoundingClientRect();
        }
    }
    if (!rect && e && 'clientX' in e) {
        return positionOverflowMenu(new DOMRect(e.clientX, e.clientY, 0, 0));
    }
    return positionOverflowMenu(rect ?? new DOMRect(8, 8, 32, 32));
}

export function ChatInboxPage() {
    const navigate = useNavigate();
    const inbox = useChatStore((s) => s.inbox);
    const inboxLoaded = useChatStore((s) => s.inboxLoaded);
    const inboxFetching = useChatStore((s) => s.inboxFetching);
    const connection = useChatStore((s) => s.connection);
    const presenceByUserId = useChatStore((s) => s.presenceByUserId);
    const sessions = useChatStore((s) => s.sessions);
    const setActiveBottomTab = useStrangerStore((s) => s.setActiveBottomTab);
    const [actionRow, setActionRow] = useState<ChatInboxItem | null>(null);
    const [menuAnchor, setMenuAnchor] = useState<OverflowMenuAnchor | null>(null);
    const [deleteConfirm, setDeleteConfirm] = useState<ChatInboxItem | null>(null);
    const [deleteForBoth, setDeleteForBoth] = useState(false);
    const [blockConfirm, setBlockConfirm] = useState<ChatInboxItem | null>(null);
    const [blockBusy, setBlockBusy] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');
    const pressTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const longPressed = useRef(false);

    const closeActions = () => {
        setActionRow(null);
        setMenuAnchor(null);
    };

    const closeDeleteConfirm = () => {
        setDeleteConfirm(null);
        setDeleteForBoth(false);
    };

    const closeBlockConfirm = () => {
        setBlockConfirm(null);
    };

    const closeSearch = () => {
        setSearchOpen(false);
        setSearchQuery('');
    };

    useEffect(() => {
        setActiveBottomTab('chat');
        ensureCurrentUserId();
        // Always refresh so Core's last_message_preview converges after edits
        // even when inboxLoaded / localStorage still hold a stale row.
        void loadInbox();
        void ensureRealtime({
            onInboxEvent: () => void loadInbox(),
        });
    }, [setActiveBottomTab]);

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        const apply = () => applyBrutalShellChrome(BRUTAL_ROUTE_BG.inbox, wa);
        apply();
        wa.onEvent?.('themeChanged', apply);
        return () => {
            wa.offEvent?.('themeChanged', apply);
        };
    }, []);

    const wsConnected = connection === 'connected';

    useEffect(() => {
        if (wsConnected) {
            return;
        }

        const jitter = Math.floor(Math.random() * 10_000);
        const intervalMs = 5_000 + jitter;
        const timer = window.setInterval(() => {
            void loadInbox();
        }, intervalMs);

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                void loadInbox();
            }
        };
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [wsConnected]);

    const hubTitle = useMemo(
        () =>
            resolveInboxHeaderTitle({
                connection,
                isSyncing: resolveInboxHubSyncing({
                    inboxLoaded,
                    inboxFetching,
                    inboxLength: inbox.length,
                }),
                steadyTitle: 'گفتگوها',
            }),
        [connection, inbox.length, inboxFetching, inboxLoaded],
    );

    const filteredInbox = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) {
            return inbox;
        }
        return inbox.filter((row) => {
            const name = (row.partner?.display_name || '').toLowerCase();
            const preview = (row.last_message_preview || '').toLowerCase();
            return name.includes(q) || preview.includes(q);
        });
    }, [inbox, searchQuery]);

    useTelegramBackButton(
        actionRow !== null || deleteConfirm !== null || blockConfirm !== null || searchOpen,
        () => {
            if (deleteConfirm) {
                closeDeleteConfirm();
                return;
            }
            if (blockConfirm) {
                closeBlockConfirm();
                return;
            }
            if (actionRow) {
                closeActions();
                return;
            }
            if (searchOpen) {
                closeSearch();
            }
        },
    );

    const startPress = (row: ChatInboxItem) => {
        longPressed.current = false;
        pressTimer.current = setTimeout(() => {
            longPressed.current = true;
            setMenuAnchor(resolveInboxMenuAnchor(row.session_id));
            setActionRow(row);
        }, 450);
    };
    const cancelPress = () => {
        if (pressTimer.current) {
            clearTimeout(pressTimer.current);
            pressTimer.current = null;
        }
    };

    const openRow = (row: ChatInboxItem) => {
        if (longPressed.current) {
            return;
        }
        useChatStore.getState().clearInboxUnread(row.session_id);
        navigate(chatThreadPath(row.session_id));
    };

    const openActions = (row: ChatInboxItem, e?: React.MouseEvent | React.KeyboardEvent) => {
        e?.preventDefault();
        e?.stopPropagation();
        cancelPress();
        setMenuAnchor(resolveInboxMenuAnchor(row.session_id, e));
        setActionRow(row);
    };

    const actionBlockStatus = actionRow
        ? sessions[actionRow.session_id]?.block_status
        : undefined;
    const actionBlockedByMe = Boolean(actionBlockStatus?.is_blocked_by_me);
    const actionBlockedByThem = Boolean(actionBlockStatus?.is_blocked_by_them);
    const actionPartnerId = actionRow?.partner?.id;
    const actionPartnerDeleted = isPartnerAccountDeleted(actionRow?.partner?.account_status);
    const reportModalOpen = useStrangerStore((s) => s.reportModalOpen);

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
                closeActions();
                closeBlockConfirm();
            });
    };

    const handleBlockMenuClick = () => {
        if (!actionPartnerId || blockBusy || !actionRow) {
            return;
        }
        if (actionBlockedByMe) {
            runBlockAction(actionPartnerId, false);
            return;
        }
        setBlockConfirm(actionRow);
        closeActions();
    };

    const deletePartnerName = deleteConfirm?.partner?.display_name || 'طرف مقابل';
    const blockPartnerName = blockConfirm?.partner?.display_name || 'طرف مقابل';
    const blockPartnerId = blockConfirm?.partner?.id;

    return (
        <>
            <div className="app-shell app-shell--with-nav app-shell--full-bleed chat-inbox-brutal-shell">
                <div className="app-shell__content chat-inbox-content chat-inbox-content--brutal">
                    <header className={`chat-inbox-brutal-header${searchOpen ? ' is-searching' : ''}`}>
                        <BrutalExpandSearch
                            open={searchOpen}
                            value={searchQuery}
                            onOpen={() => setSearchOpen(true)}
                            onClose={closeSearch}
                            onChange={setSearchQuery}
                            placeholder="جستجوی گفتگو…"
                            expandToward="start"
                            openAriaLabel="جستجوی گفتگوها"
                            closeAriaLabel="بستن جستجو"
                            inputAriaLabel="جستجوی گفتگوها"
                        />

                        <h1 className="chat-inbox-brutal-header__title">{hubTitle}</h1>

                        <span className="chat-inbox-brutal-header__spacer" aria-hidden="true" />
                    </header>

                    {inbox.length === 0 && inboxLoaded ? (
                        <div id="chat-inbox-empty" className="chat-inbox-brutal-empty" role="status">
                            <div className="chat-inbox-brutal-empty__card">
                                <div className="chat-inbox-brutal-empty__art" aria-hidden="true">
                                    <span className="chat-inbox-brutal-empty__bubble chat-inbox-brutal-empty__bubble--back">
                                        <span className="chat-inbox-brutal-empty__dots" />
                                    </span>
                                    <span className="chat-inbox-brutal-empty__bubble chat-inbox-brutal-empty__bubble--front">
                                        <span className="chat-inbox-brutal-empty__dots" />
                                    </span>
                                </div>
                                <h2 className="chat-inbox-brutal-empty__title">هنوز گفتگویی نیست</h2>
                                <button
                                    type="button"
                                    className="chat-inbox-brutal-empty__cta"
                                    onClick={() => {
                                        switchBottomTab('tag-pair-match');
                                        navigateTo(routes.strangerChat);
                                    }}
                                >
                                    مچ پیدا کن
                                </button>
                            </div>
                        </div>
                    ) : null}

                    {inbox.length > 0 && filteredInbox.length === 0 && searchQuery.trim() ? (
                        <p className="chat-inbox-brutal-empty-search">گفتگویی با این جستجو پیدا نشد.</p>
                    ) : null}

                    {inbox.length > 0 ? (
                    <div className="chat-inbox chat-inbox--brutal">
                        {filteredInbox.map((row) => {
                            const name = row.partner?.display_name || 'ناشناس';
                            const presence =
                                (row.partner?.id ? presenceByUserId[row.partner.id] : undefined) ??
                                row.partner?.presence;
                            const showOnline =
                                presence?.visibility === 'Everybody' && Boolean(presence?.is_online);
                            const isUnread = (row.unread_count ?? 0) > 0;
                            const relative = formatRelativeShort(row.last_message_at);
                            const isMine = Boolean(row.last_message_is_mine);
                            const previewText = (row.last_message_preview || '').trim() || '—';
                            const previewRead = row.last_message_read_state === 'read';

                            return (
                                <button
                                    key={row.session_id}
                                    data-session-id={row.session_id}
                                    className={`chat-inbox-row chat-inbox-row--brutal${isUnread ? ' chat-inbox-row--unread' : ''}${row.is_muted ? ' chat-inbox-row--muted' : ''}`}
                                    onClick={() => openRow(row)}
                                    onContextMenu={(e) => openActions(row, e)}
                                    onTouchStart={() => startPress(row)}
                                    onTouchEnd={cancelPress}
                                    onTouchMove={cancelPress}
                                    onMouseDown={() => startPress(row)}
                                    onMouseUp={cancelPress}
                                    onMouseLeave={cancelPress}
                                >
                                    <span className="chat-inbox-row__avatar-wrap">
                                        <InboxPartnerAvatar partner={row.partner} alt={name} />
                                        {showOnline ? (
                                            <span className="chat-inbox-row__online" aria-label="برخط" />
                                        ) : null}
                                    </span>
                                    <div className="chat-inbox-row__body">
                                        <div className="chat-inbox-row__top">
                                            <span className="chat-inbox-row__name">
                                                <span className="chat-inbox-row__name-text">{name}</span>
                                                {row.is_muted ? (
                                                    <IconBellOff
                                                        width={14}
                                                        height={14}
                                                        className="chat-inbox-row__mute"
                                                        aria-label="بی‌صدا"
                                                    />
                                                ) : null}
                                                {row.is_pinned ? (
                                                    <IconPin
                                                        filled
                                                        width={13}
                                                        height={13}
                                                        className="chat-inbox-row__pin"
                                                    />
                                                ) : null}
                                                {row.matched_via_like ? (
                                                    <MatchedViaLikeBadge size={14} />
                                                ) : null}
                                            </span>
                                        </div>
                                        <div className="chat-inbox-row__top chat-inbox-row__top--preview">
                                            <span className="chat-inbox-row__preview-text">
                                                {renderTwemojiText(previewText)}
                                            </span>
                                            <span className="chat-inbox-row__preview-meta">
                                                {isMine ? (
                                                    <ChatTicks
                                                        read={previewRead}
                                                        className="chat-inbox-row__ticks"
                                                    />
                                                ) : null}
                                                {relative ? (
                                                    <span className="chat-inbox-row__rel">{relative}</span>
                                                ) : null}
                                            </span>
                                        </div>
                                    </div>
                                    {isUnread ? (
                                        <span className="chat-inbox-row__unread-dot" aria-label="Unread" />
                                    ) : null}
                                </button>
                            );
                        })}
                    </div>
                    ) : null}
                </div>
            </div>

            <BottomNav />

            <LikeNotificationToast />

            {actionRow && menuAnchor && !deleteConfirm && !blockConfirm && !reportModalOpen ? (
                <div className="chat-overflow-menu" onClick={() => !blockBusy && closeActions()}>
                    <div
                        className="chat-overflow-menu__panel"
                        style={{ top: menuAnchor.top, left: menuAnchor.left }}
                        onClick={(e) => e.stopPropagation()}
                    >
                        <button
                            type="button"
                            className="chat-overflow-menu__item"
                            onClick={() => {
                                void togglePin(actionRow.session_id, Boolean(actionRow.is_pinned));
                                closeActions();
                            }}
                            disabled={blockBusy}
                        >
                            <IconPin className="chat-overflow-menu__item-icon" width={20} height={20} />
                            <span>{actionRow.is_pinned ? 'برداشتن سنجاق' : 'سنجاق کردن گفتگو'}</span>
                        </button>
                        <button
                            type="button"
                            className="chat-overflow-menu__item"
                            onClick={() => {
                                void toggleMute(actionRow.session_id, Boolean(actionRow.is_muted));
                                closeActions();
                            }}
                            disabled={blockBusy}
                        >
                            <IconBellOff className="chat-overflow-menu__item-icon" width={20} height={20} />
                            <span>{actionRow.is_muted ? 'فعال‌سازی اعلان' : 'بی‌صدا کردن'}</span>
                        </button>
                        {actionPartnerId && !actionBlockedByThem ? (
                            <button
                                type="button"
                                className="chat-overflow-menu__item"
                                onClick={() => void handleBlockMenuClick()}
                                disabled={blockBusy}
                            >
                                {blockBusy ? (
                                    'در حال انجام…'
                                ) : (
                                    <>
                                        <IconBlock className="chat-overflow-menu__item-icon" width={20} height={20} />
                                        <span>{actionBlockedByMe ? 'رفع مسدودیت' : 'مسدود کردن کاربر'}</span>
                                    </>
                                )}
                            </button>
                        ) : null}
                        {actionPartnerId && !actionPartnerDeleted ? (
                            <button
                                type="button"
                                className="chat-overflow-menu__item"
                                onClick={() => {
                                    closeActions();
                                    openReportModal({
                                        userId: actionPartnerId,
                                        displayName: actionRow?.partner?.display_name || 'کاربر',
                                    });
                                }}
                                disabled={blockBusy}
                            >
                                <IconFlag className="chat-overflow-menu__item-icon" width={20} height={20} />
                                <span>گزارش کاربر</span>
                            </button>
                        ) : null}
                        <button
                            type="button"
                            className="chat-overflow-menu__item is-danger"
                            onClick={() => {
                                setDeleteForBoth(false);
                                setDeleteConfirm(actionRow);
                                closeActions();
                            }}
                            disabled={blockBusy}
                        >
                            <IconTrash className="chat-overflow-menu__item-icon" width={20} height={20} />
                            <span>حذف گفتگو</span>
                        </button>
                    </div>
                </div>
            ) : null}

            {deleteConfirm ? (
                <ChatConfirmSheet
                    title="حذف گفتگو"
                    subtitle="این گفتگو از اینباکس شما حذف می‌شود. پیام‌های قبلی بعداً برای شما دیده نمی‌شوند."
                    confirmLabel="حذف"
                    icon={<IconTrash width={22} height={22} />}
                    onCancel={closeDeleteConfirm}
                    onConfirm={() => {
                        const sessionId = deleteConfirm.session_id;
                        const forBoth = deleteForBoth;
                        closeDeleteConfirm();
                        deleteChat(sessionId, forBoth);
                    }}
                >
                    <div className="chat-delete-modal__option">
                        <div className="chat-delete-modal__option-copy">
                            <p className="chat-delete-modal__option-title">
                                حذف برای <strong>{deletePartnerName}</strong> هم
                            </p>
                            <p className="chat-delete-modal__option-hint">
                                گفتگو از اینباکس طرف مقابل هم پاک می‌شود
                            </p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            aria-checked={deleteForBoth}
                            aria-label={`حذف برای ${deletePartnerName} هم`}
                            className={`search-switch${deleteForBoth ? ' search-switch--on' : ''}`}
                            onClick={() => setDeleteForBoth((v) => !v)}
                        >
                            <span className="search-switch__knob" />
                        </button>
                    </div>
                </ChatConfirmSheet>
            ) : null}

            {blockConfirm && blockPartnerId ? (
                <ChatConfirmSheet
                    title="مسدود کردن کاربر"
                    subtitle={`${blockPartnerName} دیگر نمی‌تواند به شما پیام بدهد و گفتگو برای شما قفل می‌شود.`}
                    confirmLabel={blockBusy ? 'در حال انجام…' : 'مسدود کردن'}
                    icon={<IconBlock width={22} height={22} />}
                    danger={false}
                    confirmDisabled={blockBusy}
                    onCancel={closeBlockConfirm}
                    onConfirm={() => runBlockAction(blockPartnerId, true)}
                />
            ) : null}
        </>
    );
}
