import {
    bumpLikesReceivedCount,
    loadLikesReceived,
    resolveMatchCelebrationSession,
} from '@/features/stranger/controllers/likesController';
import {
    bumpProfileViewsReceivedCount,
    loadProfileViewsReceived,
} from '@/features/stranger/controllers/profileViewsController';
import {
    handleReferralMilestoneReachedNotification,
    handleReferralQualifiedNotification,
} from '@/features/stranger/controllers/referralController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import {
    showChatMessageNotification,
    showLikedYouNotification,
    showLikesMatchedNotification,
    showProfileViewedNotification,
} from './notificationToastController';
import { chatApi } from '../api';
import { resolveClientCommands, sessionChannelName, echoPrivateChannelName, type ClientCommands } from '../realtime/commands';
import {
    registerSessionFetchChannel,
    registerUserFetchChannel,
    resetActiveClientCommands,
    setActiveClientCommands,
    unregisterSessionFetchChannel,
    unregisterUserFetchChannel,
} from '../realtime/fetchCommands';
import {
    settleFetchFailure,
    settleFetchSuccess,
    settleMemberRpcFailure,
    settleAiMatchListUpdated,
    type ChatFetchFailedPayload,
    type MemberRpcFailedPayload,
    type MemberRpcSucceededPayload,
    type MemberBootstrapSliceFetchedPayload,
} from '../realtime/fetch';
import { setMemberRpcReady } from '../realtime/memberRpcReady';
import { bindConnectionState, connectEcho, disconnectEcho, getEcho } from '../realtime/echo';
import { normalizeRealtimeMessage, messageFromSendWhisper, warnUnknownPayloadVersion } from '../realtime/payload';
import {
    clearSessionChannels,
    markSessionChannelClosed,
    markSessionChannelOpen,
} from '../realtime/sessionChannelPresence';
import { hasServerId } from '../lib/messages';
import {
    closingSystemSessionPatch,
    isClosingSystemMessage,
    mayApplyInboundChatMutation,
    sessionPatchFromInboxItem,
} from '../lib/chatFreeze';
import { useChatStore } from '../state/chatStore';
import type {
    ChatInboxItem,
    ChatMessage,
    ChatMessageDeletedPayload,
    ChatMessagePersistedPayload,
    ChatSession,
    ChatSessionDeletedPayload,
    RealtimeConfig,
    TypingUpdatedPayload,
    UserPresenceUpdatedPayload,
} from '../types';
import { routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';

type AnyChannel = {
    listen: (event: string, cb: (payload: unknown) => void) => AnyChannel;
    listenForWhisper?: (event: string, cb: (payload: unknown) => void) => AnyChannel;
    stopListening: (event: string) => AnyChannel;
    stopListeningForWhisper?: (event: string) => AnyChannel;
    whisper?: (event: string, payload: unknown) => AnyChannel;
    /** Fires after private-channel auth succeeds (Pusher/Echo). */
    subscribed?: (cb: () => void) => AnyChannel;
};

interface RealtimeCallbacks {
    onInboxEvent?: () => void;
    onNotification?: (notification: { event_type?: string; payload?: Record<string, unknown> }) => void;
    onConnected?: () => void;
}

export interface StartRealtimeOptions extends RealtimeCallbacks {
    /** When set (bootstrap.realtime), skips GET /api/realtime/config. */
    realtimeConfig?: RealtimeConfig;
}

export type WhisperSendPayload = {
    content_type: 'Text' | 'Media';
    body?: string | null;
    media_ref?: string | null;
    media_kind?: string | null;
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    media_view_mode?: string;
    media_view_duration_seconds?: number | null;
    client_message_id: string;
};

let config: RealtimeConfig | null = null;
let bridgeToken: string | null = null;
let userChannelName: string | null = null;
let userChannel: AnyChannel | null = null;
let clientCommands: ClientCommands = resolveClientCommands(null);
let heartbeatTimer: ReturnType<typeof setInterval> | null = null;
let unbindState: (() => void) | null = null;
let callbacks: RealtimeCallbacks = {};
const sessionChannels = new Map<number, AnyChannel>();
const sessionChannelKeys = new Map<number, string>();

let inboxRefreshTimer: ReturnType<typeof setTimeout> | null = null;

function log(...args: unknown[]): void {
    const stamp = new Date().toISOString();
    console.debug(`[chat-realtime] ${stamp}`, ...args);
}

function sessionSnapshot(sessionId: number): ChatSession | undefined {
    return useChatStore.getState().sessions[sessionId];
}

/** Apply a Blocked/Unmatched system line and freeze the session for further inbound merges. */
function applyClosingSystemIfNeeded(sessionId: number, message: ChatMessage): void {
    if (!isClosingSystemMessage(message) || !message.system_event) {
        return;
    }
    const store = useChatStore.getState();
    const session = store.sessions[sessionId] ?? { id: sessionId };
    store.setSession(closingSystemSessionPatch(session, message.system_event));
}

/** Contract 5.21.0 — unlock composer when recipient accepts (system_event: DirectChatAccepted). */
function applyDirectChatAcceptedIfNeeded(sessionId: number, message: ChatMessage): void {
    if (message.content_type !== 'System' || message.system_event !== 'DirectChatAccepted') {
        return;
    }
    const store = useChatStore.getState();
    const session = store.sessions[sessionId] ?? { id: sessionId };
    const previousGate = session.direct_chat_gate;
    store.setSession({
        ...session,
        status: session.status ?? 'Active',
        direct_chat_gate: {
            status: 'accepted',
            initiator_id: previousGate?.initiator_id ?? null,
            viewer_is_initiator: previousGate?.viewer_is_initiator ?? false,
            can_compose: true,
            show_resend_cta: false,
            show_accept_prompt: false,
        },
    });
}

/**
 * Sync Ended / unmatched onto the open session when inbox updates arrive
 * (partner block/unmatch may not deliver a system line into this client's store first).
 * Contract 5.19.1: use inbox `status` / `unmatched` — never denorm `is_active`.
 */
function syncSessionFreezeFromInbox(item: ChatInboxItem): void {
    const store = useChatStore.getState();
    const sessionId = Number(item?.session_id);
    if (!sessionId) {
        return;
    }
    const previous = store.sessions[sessionId];
    const patched = sessionPatchFromInboxItem(previous, item);
    if (patched) {
        store.setSession(patched);
    }
}

function scheduleInboxRefresh(): void {
    if (!callbacks.onInboxEvent || isRealtimeConnected()) {
        return;
    }
    if (inboxRefreshTimer) {
        return;
    }
    inboxRefreshTimer = setTimeout(() => {
        inboxRefreshTimer = null;
        callbacks.onInboxEvent?.();
    }, 1500);
}

let starting: Promise<boolean> | null = null;

function eventName(name: string): string {
    return name.startsWith('.') ? name : `.${name}`;
}

function findMessage(sessionId: number, message: ChatMessage): ChatMessage | undefined {
    const rows = useChatStore.getState().messages[sessionId] ?? [];
    if (hasServerId(message)) {
        return rows.find((m) => m.id === message.id);
    }
    if (message.client_message_id) {
        return rows.find((m) => m.client_message_id === message.client_message_id);
    }
    return undefined;
}

/** Reconcile an optimistic local message when `.ChatMessageSent` arrives (may still be ephemeral). */
export function reconcileSentMessage(serverMessage: ChatMessage): void {
    const sessionId = serverMessage.session_id;
    const store = useChatStore.getState();
    const normalized = normalizeRealtimeMessage(serverMessage, findMessage(sessionId, serverMessage));
    if (normalized.client_message_id) {
        store.patchOptimisticSent(sessionId, normalized.client_message_id);
    }
    store.mergeMessages(sessionId, [normalized]);
}

function stopHeartbeat(): void {
    if (heartbeatTimer) {
        clearInterval(heartbeatTimer);
        heartbeatTimer = null;
    }
}

function startHeartbeat(): void {
    stopHeartbeat();
    whisperPresenceHeartbeat();
    heartbeatTimer = setInterval(() => whisperPresenceHeartbeat(), 20_000);
}

let bootstrapRealtimeConfig: RealtimeConfig | null = null;

/** Start realtime once; concurrent/duplicate callers share the same attempt. */
export function ensureRealtime(cb: StartRealtimeOptions = {}): Promise<boolean> {
    if (getEcho()) {
        callbacks = { ...callbacks, ...cb };
        if (cb.onConnected && isRealtimeConnected()) {
            cb.onConnected();
        }
        return Promise.resolve(true);
    }
    if (!starting) {
        starting = startRealtime(cb).finally(() => {
            starting = null;
        });
    }
    return starting;
}

export async function startRealtime(options: StartRealtimeOptions = {}): Promise<boolean> {
    callbacks = options;
    if (options.realtimeConfig) {
        bootstrapRealtimeConfig = options.realtimeConfig;
    }

    const maxAttempts = 3;
    let lastError: unknown;

    for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
        try {
            const preloaded = options.realtimeConfig ?? bootstrapRealtimeConfig;
            const response = preloaded
                ? chatApi.realtimeConfigFromBootstrap(preloaded)
                : await chatApi.realtimeToken();
            if (!response.token || !response.realtime) {
                log('realtime disabled (no token/config)');
                useChatStore.getState().setRealtimeStartFailed(true);
                return false;
            }
            useChatStore.getState().setRealtimeStartFailed(false);

            config = response.realtime;
            bridgeToken = response.token;
            userChannelName = echoPrivateChannelName(config.user_channel);
            clientCommands = resolveClientCommands(config);
            setActiveClientCommands(clientCommands);

            warnUnknownPayloadVersion(response.realtime_payload_version);
            if (response.contract_version) {
                log('contract_version', response.contract_version, 'payload_v', response.realtime_payload_version);
            }

            const channelId = Number(userChannelName.split('.').pop());
            if (Number.isFinite(channelId) && channelId > 0) {
                useChatStore.getState().setCurrentUserId(channelId);
            }

            unbindState?.();
            log('echo connect', { host: config.host, port: config.port, scheme: config.scheme, auth: config.auth_endpoint });
            const echo = connectEcho(config, bridgeToken);
            unbindState = bindConnectionState(echo, (state) => {
                useChatStore.getState().setConnection(state);
                if (state === 'connected') {
                    // Private-channel auth is async — do not whisper / mark RPC ready here.
                    subscribeUserChannel();
                } else if (state === 'disconnected' || state === 'reconnecting') {
                    setMemberRpcReady(false);
                    stopHeartbeat();
                }
            });

            // Contract 5.0.0: expires_at is always null — no TTL remint.
            log('echo started');
            return true;
        } catch (error) {
            lastError = error;
            const message = error instanceof Error ? error.message : String(error);
            const retryable = /network|failed to fetch|load failed|ERR_NETWORK|timeout|timed out/i.test(message);
            log('start failed', { attempt, maxAttempts, retryable, error });
            if (!retryable || attempt >= maxAttempts) {
                break;
            }
            await new Promise((resolve) => {
                window.setTimeout(resolve, 400 * attempt);
            });
        }
    }

    log('start failed permanently', lastError);
    useChatStore.getState().setConnection('disconnected');
    useChatStore.getState().setRealtimeStartFailed(true);
    return false;
}

function teardownUserChannel(): void {
    if (!userChannel) {
        return;
    }

    setMemberRpcReady(false);
    userChannel
        .stopListening(eventName('ChatInboxUpdated'))
        .stopListening(eventName('ChatSessionDeleted'))
        .stopListening(eventName('MemberNotificationReceived'))
        .stopListening(eventName('RandomMatchStatusUpdated'))
        .stopListening(eventName('ChatMessageSent'))
        .stopListening(eventName('UserPresenceUpdated'))
        .stopListening(eventName('ChatInboxFetched'))
        .stopListening(eventName('ChatFetchFailed'))
        .stopListening(eventName('MemberRpcSucceeded'))
        .stopListening(eventName('MemberRpcFailed'))
        .stopListening(eventName('MemberBootstrapSliceFetched'))
        .stopListening(eventName('AiMatchListUpdated'));
    unregisterUserFetchChannel();
    userChannel = null;
}

function subscribeUserChannel(): void {
    const echo = getEcho();
    if (!echo || !userChannelName) {
        return;
    }

    teardownUserChannel();

    const channel = echo.private(userChannelName) as unknown as AnyChannel;
    userChannel = channel;

    channel.listen(eventName('ChatInboxUpdated'), (item: unknown) => {
        const inboxItem = item as ChatInboxItem;
        log('ChatInboxUpdated', inboxItem?.session_id);
        useChatStore.getState().upsertInboxItem(inboxItem);
        syncSessionFreezeFromInbox(inboxItem);
        if (inboxItem?.session_id) {
            resolveMatchCelebrationSession(
                inboxItem.session_id,
                inboxItem.partner?.id ?? null,
                Boolean(inboxItem.matched_via_like),
            );
        }
    });

    channel.listen(eventName('ChatSessionDeleted'), (raw: unknown) => {
        const payload = raw as ChatSessionDeletedPayload;
        const sessionId = Number(payload?.session_id);
        if (!sessionId) {
            return;
        }
        const me = useChatStore.getState().currentUserId;
        if (me != null && Number(payload.deleted_by_user_id) === me) {
            log('ChatSessionDeleted ignored (self)', sessionId);
            return;
        }
        log('ChatSessionDeleted', sessionId, payload.for_both);
        const store = useChatStore.getState();
        store.removeInboxItem(sessionId);
        store.clearSessionLocalState(sessionId);
        if (typeof window !== 'undefined' && window.location.pathname.includes(`/chat/${sessionId}`)) {
            navigateTo(routes.chatInbox, { replace: true });
        }
    });

    channel.listen(eventName('MemberNotificationReceived'), (notification: unknown) => {
        const n = notification as {
            id?: number;
            event_type?: string;
            payload?: Record<string, unknown>;
        };
        callbacks.onNotification?.(n);
        if (n.event_type === 'LikedYou') {
            bumpLikesReceivedCount(1);
            showLikedYouNotification(typeof n.id === 'number' ? n.id : undefined, n.payload ?? {});
            if (useStrangerStore.getState().activeBottomTab === 'likes') {
                void loadLikesReceived();
            }
        }
        if (n.event_type === 'ProfileViewed') {
            bumpProfileViewsReceivedCount(1);
            showProfileViewedNotification(typeof n.id === 'number' ? n.id : undefined, n.payload ?? {});
            const stranger = useStrangerStore.getState();
            if (stranger.activeBottomTab === 'likes' && stranger.likesInboxTab === 'views') {
                void loadProfileViewsReceived();
            }
        }
        if (n.event_type === 'LikesMatched') {
            showLikesMatchedNotification(typeof n.id === 'number' ? n.id : undefined, n.payload ?? {});
        }
        if (n.event_type === 'ChatMessageReceived') {
            showChatMessageNotification(n.payload ?? {}, typeof n.id === 'number' ? n.id : undefined);
        }
        if (n.event_type === 'ReferralQualified') {
            void handleReferralQualifiedNotification(n.payload ?? {});
        }
        if (n.event_type === 'ReferralMilestoneReached') {
            void handleReferralMilestoneReachedNotification(n.payload ?? {});
        }
        scheduleInboxRefresh();
    });

    channel.listen(eventName('RandomMatchStatusUpdated'), () => {
        scheduleInboxRefresh();
    });

    channel.listen(eventName('ChatMessageSent'), (raw: unknown) => {
        const payload = raw as ChatMessage & { realtime_payload_version?: number };
        warnUnknownPayloadVersion(payload.realtime_payload_version);
        if (!mayApplyInboundChatMutation(sessionSnapshot(payload.session_id))) {
            return;
        }
        reconcileSentMessage(payload);
    });

    channel.listen(eventName('UserPresenceUpdated'), (raw: unknown) => {
        const payload = raw as UserPresenceUpdatedPayload;
        if (payload?.user_id && payload.presence) {
            useChatStore.getState().setPartnerPresence(payload.user_id, payload.presence);
        }
    });

    channel.listen(eventName('ChatInboxFetched'), (raw: unknown) => {
        const payload = raw as { request_id?: string };
        settleFetchSuccess(payload.request_id, raw);
    });

    channel.listen(eventName('ChatFetchFailed'), (raw: unknown) => {
        settleFetchFailure(raw as ChatFetchFailedPayload);
    });

    channel.listen(eventName('MemberRpcSucceeded'), (raw: unknown) => {
        const payload = raw as MemberRpcSucceededPayload;
        settleFetchSuccess(payload.request_id, payload);
    });

    channel.listen(eventName('MemberRpcFailed'), (raw: unknown) => {
        settleMemberRpcFailure(raw as MemberRpcFailedPayload);
    });

    channel.listen(eventName('MemberBootstrapSliceFetched'), (raw: unknown) => {
        const payload = raw as MemberBootstrapSliceFetchedPayload;
        settleFetchSuccess(payload.request_id, payload);
    });

    channel.listen(eventName('AiMatchListUpdated'), (raw: unknown) => {
        settleAiMatchListUpdated(raw);
    });

    // Echo.private() returns immediately; membership is only valid after auth.
    // Whispers before that → pusher:error 4009 "not a member of the specified channel".
    const channelNameAtSubscribe = userChannelName;
    channel.subscribed?.(() => {
        if (userChannel !== channel || userChannelName !== channelNameAtSubscribe) {
            return;
        }
        registerUserFetchChannel(channel);
        setMemberRpcReady(true);
        startHeartbeat();
        callbacks.onConnected?.();
        log(`user channel subscribed: ${userChannelName}`);
    });

    // Fallback if subscribed() is unavailable (should not happen with pusher-js).
    if (typeof channel.subscribed !== 'function') {
        registerUserFetchChannel(channel);
        setMemberRpcReady(true);
        startHeartbeat();
        callbacks.onConnected?.();
        log(`user channel ready (no subscribed hook): ${userChannelName}`);
    }
}

export function subscribeSession(sessionId: number): void {
    const echo = getEcho();
    if (!echo || sessionChannels.has(sessionId)) {
        return;
    }

    const store = useChatStore.getState();
    const channelKey = sessionChannelName(config, sessionId);
    const channel = echo.private(channelKey) as unknown as AnyChannel;

    channel.listen(eventName('ChatMessageReceived'), (raw: unknown) => {
        const payload = raw as ChatMessage & { realtime_payload_version?: number };
        warnUnknownPayloadVersion(payload.realtime_payload_version);
        // Sender already has the optimistic / ChatMessageSent row — skip own echo
        // so a lean/empty body cannot wipe local text (Core SPA does the same).
        const me = useChatStore.getState().currentUserId;
        if (me != null && payload.sender_id === me) {
            return;
        }
        const session = sessionSnapshot(sessionId);
        if (!mayApplyInboundChatMutation(session)) {
            return;
        }
        const existing = findMessage(sessionId, payload);
        const normalized = normalizeRealtimeMessage(payload, existing);
        store.mergeMessages(sessionId, [normalized]);
        applyClosingSystemIfNeeded(sessionId, normalized);
        applyDirectChatAcceptedIfNeeded(sessionId, normalized);
        store.releaseLocallyReadSession(sessionId);
    });

    // Peer whisper arrives before `.ChatMessageReceived` / persist. Trust `data.body`.
    channel.listenForWhisper?.(clientCommands.sendMessage, (raw: unknown) => {
        const ephemeral = messageFromSendWhisper(sessionId, raw);
        if (!ephemeral?.client_message_id) {
            return;
        }
        const me = useChatStore.getState().currentUserId;
        if (me != null && ephemeral.sender_id === me) {
            return;
        }
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        const existing = findMessage(sessionId, ephemeral);
        // If whisper omitted sender_id (usual), keep existing sender or leave 0 until server event.
        const merged = normalizeRealtimeMessage(
            {
                ...ephemeral,
                sender_id: ephemeral.sender_id || existing?.sender_id || 0,
                created_at: existing?.created_at ?? ephemeral.created_at,
            },
            existing,
        );
        store.mergeMessages(sessionId, [merged]);
        applyClosingSystemIfNeeded(sessionId, merged);
        applyDirectChatAcceptedIfNeeded(sessionId, merged);
    });

    channel.listen(eventName('ChatMessagePersisted'), (raw: unknown) => {
        const payload = raw as ChatMessagePersistedPayload;
        if (!payload?.client_message_id || !payload.id) {
            return;
        }
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        if (!store.rebindPersisted(payload)) {
            // No local ephemeral row — do not invent an empty stub (contract 5.17.0).
            void import('./chatController').then(({ syncEntryWindow }) => {
                void syncEntryWindow(sessionId);
            });
        }
    });

    channel.listen(eventName('ChatMessageDeleted'), (raw: unknown) => {
        const payload = raw as ChatMessageDeletedPayload;
        if (!payload) {
            return;
        }
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        store.applyMessageDeleted(sessionId, {
            message_id: payload.message_id,
            client_message_id: payload.client_message_id,
        });
    });

    channel.listen(eventName('ChatMessageUpdated'), (payload: unknown) => {
        const p = payload as {
            viewer_user_id?: number;
            message?: ChatMessage & { body?: string | null; edited_at?: string | null; is_edited?: boolean };
        };
        if (!p.message) {
            return;
        }
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        const me = useChatStore.getState().currentUserId;
        if (me != null && p.viewer_user_id != null && p.viewer_user_id !== me) {
            return;
        }
        const existing = findMessage(sessionId, p.message);
        const rawBody =
            typeof p.message.body === 'string' && p.message.body.length > 0 ? p.message.body : null;
        const isEdit = Boolean(p.message.is_edited || p.message.edited_at);
        // Apply edit body from the raw payload before normalize coalesce can keep a stale row.
        if (isEdit && rawBody) {
            store.applyMessageEdited(sessionId, {
                message_id: p.message.id ?? null,
                client_message_id: p.message.client_message_id ?? null,
                body: rawBody,
                edited_at: p.message.edited_at ?? null,
            });
        }
        const normalized = normalizeRealtimeMessage(p.message, findMessage(sessionId, p.message) ?? existing);
        store.mergeMessages(sessionId, [normalized]);
    });

    channel.listen(eventName('ChatReadReceiptUpdated'), (payload: unknown) => {
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        store.applyReadReceipt(sessionId, payload as Parameters<typeof store.applyReadReceipt>[1]);
    });

    channel.listen(eventName('ChatReactionUpdated'), (payload: unknown) => {
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        store.applyReaction(sessionId, payload as Parameters<typeof store.applyReaction>[1]);
    });

    channel.listen(eventName('TypingUpdated'), (raw: unknown) => {
        const payload = raw as TypingUpdatedPayload;
        const me = useChatStore.getState().currentUserId;
        if (!payload || payload.session_id !== sessionId) {
            return;
        }
        if (me != null && payload.user_id === me) {
            return;
        }
        if (!mayApplyInboundChatMutation(sessionSnapshot(sessionId))) {
            return;
        }
        store.setTyping(sessionId, Boolean(payload.is_typing));
    });

    channel.listen(eventName('ChatMessagesFetched'), (raw: unknown) => {
        const payload = raw as { request_id?: string };
        settleFetchSuccess(payload.request_id, raw);
    });

    channel.listen(eventName('ChatMessagesDeletedFetched'), (raw: unknown) => {
        const payload = raw as { request_id?: string };
        settleFetchSuccess(payload.request_id, raw);
    });

    channel.listen(eventName('ChatMessagesEditedFetched'), (raw: unknown) => {
        const payload = raw as { request_id?: string };
        settleFetchSuccess(payload.request_id, raw);
    });

    channel.listen(eventName('ChatFetchFailed'), (raw: unknown) => {
        settleFetchFailure(raw as ChatFetchFailedPayload);
    });

    registerSessionFetchChannel(sessionId, channel);

    sessionChannels.set(sessionId, channel);
    sessionChannelKeys.set(sessionId, channelKey);
    markSessionChannelOpen(sessionId);
    log('subscribed session', sessionId, channelKey);
}

export function unsubscribeSession(sessionId: number): void {
    const echo = getEcho();
    const channel = sessionChannels.get(sessionId);
    const channelKey = sessionChannelKeys.get(sessionId);
    if (!echo || !channel || !channelKey) {
        return;
    }
    channel
        .stopListening(eventName('ChatMessageReceived'))
        .stopListening(eventName('ChatMessagePersisted'))
        .stopListening(eventName('ChatMessageDeleted'))
        .stopListening(eventName('ChatMessageUpdated'))
        .stopListening(eventName('ChatReadReceiptUpdated'))
        .stopListening(eventName('ChatReactionUpdated'))
        .stopListening(eventName('TypingUpdated'))
        .stopListening(eventName('ChatMessagesFetched'))
        .stopListening(eventName('ChatMessagesDeletedFetched'))
        .stopListening(eventName('ChatMessagesEditedFetched'))
        .stopListening(eventName('ChatFetchFailed'));
    channel.stopListeningForWhisper?.(clientCommands.sendMessage);
    unregisterSessionFetchChannel(sessionId);
    echo.leave(channelKey);
    sessionChannels.delete(sessionId);
    sessionChannelKeys.delete(sessionId);
    markSessionChannelClosed(sessionId);
    useChatStore.getState().setTyping(sessionId, false);
}

export function whisperSendMessage(sessionId: number, payload: WhisperSendPayload): boolean {
    const channel = sessionChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(clientCommands.sendMessage, payload);
    return true;
}

export function whisperMarkRead(sessionId: number, lastReadMessageId: number): boolean {
    const channel = sessionChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(clientCommands.markRead, { last_read_message_id: lastReadMessageId });
    return true;
}

export function whisperReaction(sessionId: number, messageId: number, emoji: string | null): void {
    const channel = sessionChannels.get(sessionId);
    if (!channel?.whisper) {
        return;
    }
    if (emoji) {
        channel.whisper(clientCommands.setReaction, { message_id: messageId, emoji });
    } else {
        channel.whisper(clientCommands.removeReaction, { message_id: messageId });
    }
}

export function whisperMediaView(sessionId: number, messageId: number, open: boolean, elapsedMs?: number): void {
    const channel = sessionChannels.get(sessionId);
    if (!channel?.whisper) {
        return;
    }
    if (open) {
        channel.whisper(clientCommands.openMediaView, { message_id: messageId });
    } else {
        channel.whisper(clientCommands.closeMediaView, {
            message_id: messageId,
            elapsed_ms: elapsedMs ?? 0,
        });
    }
}

export function whisperTyping(sessionId: number, isTyping: boolean): void {
    sessionChannels.get(sessionId)?.whisper?.(clientCommands.typing, { is_typing: isTyping });
}

export function whisperPresenceHeartbeat(): void {
    userChannel?.whisper?.(clientCommands.presenceHeartbeat, {});
}

export function stopRealtime(): void {
    log('WS teardown requested');
    if (inboxRefreshTimer) {
        clearTimeout(inboxRefreshTimer);
        inboxRefreshTimer = null;
    }
    stopHeartbeat();
    unbindState?.();
    unbindState = null;
    sessionChannels.clear();
    sessionChannelKeys.clear();
    clearSessionChannels();
    teardownUserChannel();
    disconnectEcho();
    setMemberRpcReady(false);
    useChatStore.getState().setConnection('disconnected');
    config = null;
    bridgeToken = null;
    userChannelName = null;
    bootstrapRealtimeConfig = null;
    clientCommands = resolveClientCommands(null);
    resetActiveClientCommands();
}

export function isRealtimeConnected(): boolean {
    return useChatStore.getState().connection === 'connected';
}

export function hasSessionChannel(sessionId: number): boolean {
    return sessionChannels.has(sessionId);
}
