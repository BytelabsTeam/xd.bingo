import type { ChatMessage, MediaKind, MediaViewMode } from '@/types/api';

type SessionChannel = ReturnType<import('laravel-echo').default<'reverb'>['private']>;

const sessionChannels = new Map<number, SessionChannel>();

export class RealtimeNotConnectedError extends Error {
    constructor(message = 'WebSocket is not connected') {
        super(message);
        this.name = 'RealtimeNotConnectedError';
    }
}

function getSessionChannel(sessionId: number): SessionChannel | undefined {
    return sessionChannels.get(sessionId);
}

function whisperSessionCommand(
    sessionId: number,
    event: string,
    data: Record<string, unknown>,
): boolean {
    const channel = getSessionChannel(sessionId);
    if (!channel) {
        return false;
    }

    channel.whisper(event, data);

    return true;
}

function requireWhisperSessionCommand(
    sessionId: number,
    event: string,
    data: Record<string, unknown>,
): void {
    if (!whisperSessionCommand(sessionId, event, data)) {
        throw new RealtimeNotConnectedError();
    }
}

export function registerSessionCommandChannel(
    sessionId: number,
    channel: SessionChannel,
): void {
    sessionChannels.set(sessionId, channel);
}

export function unregisterSessionCommandChannel(sessionId: number): void {
    sessionChannels.delete(sessionId);
}

type UserChannel = ReturnType<import('laravel-echo').default<'reverb'>['private']>;

let userCommandChannel: UserChannel | undefined;

export function registerUserCommandChannel(channel: UserChannel): void {
    userCommandChannel = channel;
}

export function unregisterUserCommandChannel(): void {
    userCommandChannel = undefined;
}

function whisperUserCommand(event: string, data: Record<string, unknown> = {}): boolean {
    if (!userCommandChannel) {
        return false;
    }

    userCommandChannel.whisper(event, data);

    return true;
}

export function sendPresenceHeartbeat(wsConnected: boolean): void {
    if (!wsConnected) {
        return;
    }

    whisperUserCommand('presence-heartbeat');
}

export function hasUserCommandChannel(): boolean {
    return userCommandChannel != null;
}

export function hasSessionCommandChannel(sessionId: number): boolean {
    return sessionChannels.has(sessionId);
}

export function whisperFetchInbox(data: {
    request_id: string;
    page?: number;
    per_page?: number;
}): boolean {
    return whisperUserCommand('fetch-inbox', data);
}

export function whisperMemberRpc(data: {
    request_id: string;
    method: string;
    path: string;
    params?: Record<string, unknown>;
}): boolean {
    return whisperUserCommand('member-rpc', data);
}

export function whisperBootstrapSlice(
    slice: 'profile' | 'subscription' | 'entitlements' | 'remaining_quotas' | 'likes' | 'profile_views' | 'realtime',
    data: { request_id: string },
): boolean {
    return whisperUserCommand(`bootstrap-${slice}`, data);
}



export function whisperFetchMessages(
    sessionId: number,
    data: {
        request_id: string;
        page?: number;
        per_page?: number;
        after_id?: number;
        before_id?: number;
    },
): boolean {
    return whisperSessionCommand(sessionId, 'fetch-messages', data);
}

export function whisperFetchDeletedMessages(
    sessionId: number,
    data: {
        request_id: string;
        since?: number;
    },
): boolean {
    return whisperSessionCommand(sessionId, 'fetch-deleted-messages', data);
}

export function whisperFetchEditedMessages(
    sessionId: number,
    data: {
        request_id: string;
        since?: number;
    },
): boolean {
    return whisperSessionCommand(sessionId, 'fetch-edited-messages', data);
}

export function sendTypingIndicator(
    sessionId: number,
    isTyping: boolean,
    wsConnected: boolean,
): void {
    if (!wsConnected) {
        return;
    }

    whisperSessionCommand(sessionId, 'typing', { is_typing: isTyping });
}

export type SendChatMessagePayload = {
    content_type: 'Text' | 'Media';
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
    client_message_id: string;
};

export function sendChatMessage(
    sessionId: number,
    payload: SendChatMessagePayload,
    wsConnected: boolean,
): Promise<void> {
    if (!wsConnected) {
        return Promise.reject(new RealtimeNotConnectedError());
    }

    requireWhisperSessionCommand(sessionId, 'send-message', payload);

    return Promise.resolve();
}

export async function markSessionRead(
    sessionId: number,
    lastReadMessageId: number,
    wsConnected: boolean,
): Promise<void> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    requireWhisperSessionCommand(sessionId, 'mark-read', {
        last_read_message_id: lastReadMessageId,
    });
}

export async function setMessageReaction(
    sessionId: number,
    messageId: number,
    emoji: import('@/lib/chat-reactions').ChatReactionEmoji,
    wsConnected: boolean,
): Promise<ChatMessage> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    requireWhisperSessionCommand(sessionId, 'set-reaction', {
        message_id: messageId,
        emoji,
    });

    return { id: messageId, session_id: sessionId } as ChatMessage;
}

export async function removeMessageReaction(
    sessionId: number,
    messageId: number,
    wsConnected: boolean,
): Promise<ChatMessage> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    requireWhisperSessionCommand(sessionId, 'remove-reaction', {
        message_id: messageId,
    });

    return { id: messageId, session_id: sessionId } as ChatMessage;
}

export async function deleteChatMessage(
    sessionId: number,
    params: { messageId?: number | null; clientMessageId?: string | null },
    wsConnected: boolean,
): Promise<void> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    const data: Record<string, unknown> = {};
    if (params.messageId != null && params.messageId > 0) {
        data.message_id = params.messageId;
    }
    if (params.clientMessageId) {
        data.client_message_id = params.clientMessageId;
    }

    requireWhisperSessionCommand(sessionId, 'delete-message', data);
}

export async function editChatMessage(
    sessionId: number,
    params: {
        messageId?: number | null;
        clientMessageId?: string | null;
        body: string;
    },
    wsConnected: boolean,
): Promise<void> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    const data: Record<string, unknown> = {
        body: params.body,
    };
    if (params.messageId != null && params.messageId > 0) {
        data.message_id = params.messageId;
    }
    if (params.clientMessageId) {
        data.client_message_id = params.clientMessageId;
    }

    requireWhisperSessionCommand(sessionId, 'edit-message', data);
}

export async function openMediaView(
    sessionId: number,
    messageId: number,
    wsConnected: boolean,
): Promise<ChatMessage> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    requireWhisperSessionCommand(sessionId, 'open-media-view', {
        message_id: messageId,
    });

    return { id: messageId, session_id: sessionId } as ChatMessage;
}

export async function closeMediaView(
    sessionId: number,
    messageId: number,
    elapsedMs: number | undefined,
    wsConnected: boolean,
): Promise<ChatMessage> {
    if (!wsConnected) {
        throw new RealtimeNotConnectedError();
    }

    requireWhisperSessionCommand(sessionId, 'close-media-view', {
        message_id: messageId,
        ...(elapsedMs != null ? { elapsed_ms: elapsedMs } : {}),
    });

    return { id: messageId, session_id: sessionId } as ChatMessage;
}
