import type { ChatMessage, ChatReactionEmoji } from '@/types/api';

export interface ChatReadReceiptPayload {
    reader_user_id: number;
    last_read_message_id: number;
    partner_last_read_message_id: number;
}

export interface ChatReactionUpdatedPayload {
    message_id: number;
    actor_user_id: number;
    action: 'set' | 'remove';
    emoji?: ChatReactionEmoji | string | null;
    reactions: ChatMessage['reactions'];
}

/** Mirrors ChatMessageResource read_state / is_read semantics for live WS patches. */
export function applyReadReceiptToMessages(
    messages: ChatMessage[],
    payload: ChatReadReceiptPayload,
    viewerUserId: number | undefined,
): ChatMessage[] {
    if (viewerUserId == null) {
        return messages;
    }

    return messages.map((message) => {
        const isOwn = message.sender_id === viewerUserId;

        if (payload.reader_user_id === viewerUserId) {
            if (!isOwn) {
                return {
                    ...message,
                    is_read: message.id <= payload.last_read_message_id,
                };
            }

            return message;
        }

        if (isOwn) {
            const readState =
                message.id <= payload.last_read_message_id ? ('read' as const) : ('sent' as const);
            return { ...message, read_state: readState };
        }

        return message;
    });
}

export function applyReactionToMessages(
    messages: ChatMessage[],
    payload: ChatReactionUpdatedPayload,
    viewerUserId: number | undefined,
): ChatMessage[] {
    return messages.map((message) => {
        if (message.id !== payload.message_id) {
            return message;
        }

        const previous = message.reactions ?? [];
        const reactions = (payload.reactions ?? []).map((group) => {
            const prevGroup = previous.find((row) => row.emoji === group.emoji);
            let reacted = prevGroup?.reacted ?? prevGroup?.includes_me ?? group.reacted ?? false;

            if (payload.actor_user_id === viewerUserId) {
                if (payload.action === 'remove') {
                    reacted = false;
                } else if (payload.action === 'set' && payload.emoji === group.emoji) {
                    reacted = true;
                } else if (payload.action === 'set') {
                    reacted = false;
                }
            }

            return { ...group, reacted };
        });

        return { ...message, reactions };
    });
}

/** Best-effort local reaction state before WS broadcast round-trip. */
export function buildOptimisticReactionMessage(
    message: ChatMessage,
    emoji: ChatReactionEmoji,
    remove: boolean,
): ChatMessage {
    const previous = message.reactions ?? [];
    const mine = previous.find((row) => row.reacted ?? row.includes_me);

    if (remove) {
        const reactions = previous
            .map((row) => {
                if (!(row.reacted ?? row.includes_me)) {
                    return row;
                }

                return {
                    ...row,
                    count: Math.max(0, row.count - 1),
                    reacted: false,
                    includes_me: false,
                };
            })
            .filter((row) => row.count > 0);

        return { ...message, reactions };
    }

    let reactions = previous.map((row) => ({
        ...row,
        reacted: false,
        includes_me: false,
    }));

    if (mine && mine.emoji !== emoji) {
        reactions = reactions
            .map((row) =>
                row.emoji === mine.emoji ? { ...row, count: Math.max(0, row.count - 1) } : row,
            )
            .filter((row) => row.count > 0);
    }

    const existing = reactions.find((row) => row.emoji === emoji);
    if (existing) {
        reactions = reactions.map((row) =>
            row.emoji === emoji
                ? {
                      ...row,
                      count: mine?.emoji === emoji ? row.count : row.count + 1,
                      reacted: true,
                      includes_me: true,
                  }
                : row,
        );
    } else {
        reactions = [...reactions, { emoji, count: 1, reacted: true, includes_me: true }];
    }

    return { ...message, reactions };
}
