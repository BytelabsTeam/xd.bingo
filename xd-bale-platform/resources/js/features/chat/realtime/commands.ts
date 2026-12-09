import type { RealtimeConfig } from '../types';

/**
 * Echo.whisper(event) prefixes `client-` on the wire.
 * Pass short names here (e.g. `send-message` → `client-send-message`).
 * Do NOT pass `client-…` or the wire event becomes `client-client-…`.
 */
export const DEFAULT_CLIENT_COMMANDS = {
    sendMessage: 'send-message',
    markRead: 'mark-read',
    setReaction: 'set-reaction',
    removeReaction: 'remove-reaction',
    deleteMessage: 'delete-message',
    deleteChat: 'delete-chat',
    openMediaView: 'open-media-view',
    closeMediaView: 'close-media-view',
    typing: 'typing',
    presenceHeartbeat: 'presence-heartbeat',
    fetchInbox: 'fetch-inbox',
    fetchMessages: 'fetch-messages',
    fetchDeletedMessages: 'fetch-deleted-messages',
    editMessage: 'edit-message',
    fetchEditedMessages: 'fetch-edited-messages',
} as const;

export type ClientCommands = {
    sendMessage: string;
    markRead: string;
    setReaction: string;
    removeReaction: string;
    deleteMessage: string;
    deleteChat: string;
    openMediaView: string;
    closeMediaView: string;
    typing: string;
    presenceHeartbeat: string;
    fetchInbox: string;
    fetchMessages: string;
    fetchDeletedMessages: string;
    editMessage: string;
    fetchEditedMessages: string;
};

/** Strip optional `client-` prefix so Echo can add it once. */
export function toWhisperEvent(command: string): string {
    return command.startsWith('client-') ? command.slice('client-'.length) : command;
}

/** Resolve whisper command names from Core realtime config (falls back to contract defaults). */
export function resolveClientCommands(config: RealtimeConfig | null): ClientCommands {
    const commands = config?.client_commands;
    if (!commands?.length) {
        return { ...DEFAULT_CLIENT_COMMANDS };
    }

    const find = (prefix: string, fallback: string): string => {
        const match = commands.find((c) => c === fallback || c.includes(prefix) || toWhisperEvent(c) === fallback);
        return toWhisperEvent(match ?? fallback);
    };

    return {
        sendMessage: find('send-message', DEFAULT_CLIENT_COMMANDS.sendMessage),
        markRead: find('mark-read', DEFAULT_CLIENT_COMMANDS.markRead),
        setReaction: find('set-reaction', DEFAULT_CLIENT_COMMANDS.setReaction),
        removeReaction: find('remove-reaction', DEFAULT_CLIENT_COMMANDS.removeReaction),
        deleteMessage: find('delete-message', DEFAULT_CLIENT_COMMANDS.deleteMessage),
        deleteChat: find('delete-chat', DEFAULT_CLIENT_COMMANDS.deleteChat),
        openMediaView: find('open-media-view', DEFAULT_CLIENT_COMMANDS.openMediaView),
        closeMediaView: find('close-media-view', DEFAULT_CLIENT_COMMANDS.closeMediaView),
        typing: find('typing', DEFAULT_CLIENT_COMMANDS.typing),
        presenceHeartbeat: find('presence-heartbeat', DEFAULT_CLIENT_COMMANDS.presenceHeartbeat),
        fetchInbox: find('fetch-inbox', DEFAULT_CLIENT_COMMANDS.fetchInbox),
        fetchMessages: find('fetch-messages', DEFAULT_CLIENT_COMMANDS.fetchMessages),
        fetchDeletedMessages: find('fetch-deleted-messages', DEFAULT_CLIENT_COMMANDS.fetchDeletedMessages),
        editMessage: find('edit-message', DEFAULT_CLIENT_COMMANDS.editMessage),
        fetchEditedMessages: find('fetch-edited-messages', DEFAULT_CLIENT_COMMANDS.fetchEditedMessages),
    };
}

/** Default session-channel events (contract 2.13.0 + 2.23.0 delete + 3.10.0 edit). */
export const DEFAULT_SESSION_EVENTS = [
    'ChatMessageReceived',
    'ChatMessagePersisted',
    'ChatMessageUpdated',
    'ChatMessageDeleted',
    'ChatReadReceiptUpdated',
    'ChatReactionUpdated',
    'TypingUpdated',
    'ChatMessagesFetched',
    'ChatMessagesDeletedFetched',
    'ChatMessagesEditedFetched',
] as const;

/** Default user-channel events (contract 2.13.0 + 5.0.0 RPC + 5.1.0 delete chat). */
export const DEFAULT_USER_EVENTS = [
    'ChatInboxUpdated',
    'ChatSessionDeleted',
    'MemberNotificationReceived',
    'RandomMatchStatusUpdated',
    'ChatMessageSent',
    'UserPresenceUpdated',
    'MemberRpcSucceeded',
    'MemberRpcFailed',
    'MemberBootstrapSliceFetched',
    'AiMatchListUpdated',
] as const;

/**
 * Laravel Echo's `.private()` prepends `private-` to the name you pass.
 * Core config documents the fully-qualified channel (`private-session.`, `user.42`);
 * strip the prefix so we subscribe to the same channel Core broadcasts on.
 */
export function echoPrivateChannelName(channel: string): string {
    return channel.startsWith('private-') ? channel.slice('private-'.length) : channel;
}

export function sessionChannelName(config: RealtimeConfig | null, sessionId: number): string {
    let prefix = config?.session_channel_prefix ?? 'session.';
    prefix = echoPrivateChannelName(prefix.endsWith('.') ? prefix.slice(0, -1) : prefix);
    const normalized = prefix.endsWith('.') ? prefix : `${prefix}.`;
    return `${normalized}${sessionId}`;
}
