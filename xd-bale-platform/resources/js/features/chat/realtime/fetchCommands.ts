import type { ClientCommands } from './commands';
import { DEFAULT_CLIENT_COMMANDS } from './commands';

type WhisperChannel = {
    whisper?: (event: string, payload: unknown) => unknown;
};

let userCommandChannel: WhisperChannel | null = null;
const sessionCommandChannels = new Map<number, WhisperChannel>();
let activeClientCommands: ClientCommands = { ...DEFAULT_CLIENT_COMMANDS };

export function setActiveClientCommands(commands: ClientCommands): void {
    activeClientCommands = commands;
}

export function resetActiveClientCommands(): void {
    activeClientCommands = { ...DEFAULT_CLIENT_COMMANDS };
}

export function registerUserFetchChannel(channel: WhisperChannel): void {
    userCommandChannel = channel;
    notifyUserChannelRegistered();
}

export function unregisterUserFetchChannel(): void {
    userCommandChannel = null;
}

export function registerSessionFetchChannel(sessionId: number, channel: WhisperChannel): void {
    sessionCommandChannels.set(sessionId, channel);
    notifySessionChannelRegistered(sessionId);
}

export function unregisterSessionFetchChannel(sessionId: number): void {
    sessionCommandChannels.delete(sessionId);
}

export function hasUserCommandChannel(): boolean {
    return userCommandChannel != null;
}

export function hasSessionCommandChannel(sessionId: number): boolean {
    return sessionCommandChannels.has(sessionId);
}

export function whisperFetchInbox(
    data: { request_id: string; page?: number; per_page?: number },
): boolean {
    if (!userCommandChannel?.whisper) {
        return false;
    }
    userCommandChannel.whisper(activeClientCommands.fetchInbox, data);
    return true;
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
    const channel = sessionCommandChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(activeClientCommands.fetchMessages, data);
    return true;
}

export function whisperFetchDeletedMessages(
    sessionId: number,
    data: { request_id: string; since: number },
): boolean {
    const channel = sessionCommandChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(activeClientCommands.fetchDeletedMessages, data);
    return true;
}

export function whisperDeleteMessage(
    sessionId: number,
    data: { message_id?: number; client_message_id?: string },
): boolean {
    const channel = sessionCommandChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(activeClientCommands.deleteMessage, data);
    return true;
}

export function whisperDeleteChat(data: { session_id: number; for_both?: boolean }): boolean {
    if (!userCommandChannel?.whisper) {
        return false;
    }
    userCommandChannel.whisper(activeClientCommands.deleteChat, data);
    return true;
}

export function whisperEditMessage(
    sessionId: number,
    data: { message_id?: number; client_message_id?: string; body: string },
): boolean {
    const channel = sessionCommandChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(activeClientCommands.editMessage, data);
    return true;
}

export function whisperFetchEditedMessages(
    sessionId: number,
    data: { request_id: string; since: number },
): boolean {
    const channel = sessionCommandChannels.get(sessionId);
    if (!channel?.whisper) {
        return false;
    }
    channel.whisper(activeClientCommands.fetchEditedMessages, data);
    return true;
}

/** Echo.whisper prefixes `client-` — pass short names. */
export function whisperMemberRpc(data: {
    request_id: string;
    method: string;
    path: string;
    params?: Record<string, unknown>;
    /** X-Platform equivalent on client-member-rpc (contract 5.0.1). */
    platform?: string;
}): boolean {
    if (!userCommandChannel?.whisper) {
        return false;
    }
    userCommandChannel.whisper('member-rpc', data);
    return true;
}

export function whisperBootstrapSlice(
    slice: 'profile' | 'subscription' | 'entitlements' | 'remaining_quotas' | 'likes' | 'profile_views' | 'realtime',
    data: { request_id: string },
): boolean {
    if (!userCommandChannel?.whisper) {
        return false;
    }
    userCommandChannel.whisper(`bootstrap-${slice}`, data);
    return true;
}

const userChannelWaiters = new Set<() => void>();

export function notifyUserChannelRegistered(): void {
    for (const wake of Array.from(userChannelWaiters)) {
        userChannelWaiters.delete(wake);
        wake();
    }
}

/** Resolves when a user whisper channel is registered (queues across reconnect). */
export function waitForUserChannelWhisper(): Promise<void> {
    if (userCommandChannel?.whisper) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        const wake = (): void => {
            userChannelWaiters.delete(wake);
            resolve();
        };
        userChannelWaiters.add(wake);
        if (userCommandChannel?.whisper) {
            wake();
        }
    });
}

const sessionChannelWaiters = new Map<number, Set<() => void>>();

export function notifySessionChannelRegistered(sessionId: number): void {
    const set = sessionChannelWaiters.get(sessionId);
    if (!set) {
        return;
    }
    for (const wake of Array.from(set)) {
        set.delete(wake);
        wake();
    }
}

/** Resolves when a session whisper channel is registered (queues across reconnect). */
export function waitForSessionChannelWhisper(sessionId: number): Promise<void> {
    if (sessionCommandChannels.get(sessionId)?.whisper) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        const wake = (): void => {
            sessionChannelWaiters.get(sessionId)?.delete(wake);
            resolve();
        };
        let set = sessionChannelWaiters.get(sessionId);
        if (!set) {
            set = new Set();
            sessionChannelWaiters.set(sessionId, set);
        }
        set.add(wake);
        if (sessionCommandChannels.get(sessionId)?.whisper) {
            wake();
        }
    });
}
