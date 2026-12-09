import { useCallback, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import {
    removeMessageReaction as realtimeRemoveReaction,
    setMessageReaction as realtimeSetReaction,
} from '@/lib/realtime-commands';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import type { ReactionBurst } from '@/components/chat/ChatReactionBurstLayer';
import type { MessageActionAnchor } from '@/components/chat/ChatMessageActionMenu';
import {
    CHAT_ACTION_MENU_CLOSE_MS,
    messageHasOwnReaction,
    waitForReactionBurstAnchor,
    waitMs,
} from '@/lib/chat-reaction-burst';
import { buildOptimisticReactionMessage } from '@/lib/chat-realtime-patches';
import type { ChatReactionEmoji } from '@/lib/chat-reactions';
import type { ChatMessage } from '@/types/api';

export function useChatReactions(params: {
    sessionId: number | null;
    isSessionActive: boolean;
    wsConnected: boolean;
    locale: string;
    patchMessage: (message: ChatMessage) => void;
    toast: (opts: { title: string; variant?: 'destructive' }) => void;
    t: (key: string) => string;
}) {
    const { sessionId, isSessionActive, wsConnected, locale, patchMessage, toast, t } = params;
    const queryClient = useQueryClient();

    const [actionAnchor, setActionAnchor] = useState<MessageActionAnchor | null>(null);
    const [reactionBursts, setReactionBursts] = useState<ReactionBurst[]>([]);

    const handleOpenActions = useCallback(
        (
            msg: ChatBubbleMessage,
            anchorEl: HTMLElement,
            layout: { isFirstInGroup: boolean; isLastInGroup: boolean },
        ) => {
            setActionAnchor({
                message: msg,
                rect: anchorEl.getBoundingClientRect(),
                locale,
                isFirstInGroup: layout.isFirstInGroup,
                isLastInGroup: layout.isLastInGroup,
            });
        },
        [locale],
    );

    const handleReactionPick = useCallback(
        async (msg: ChatBubbleMessage, emoji: ChatReactionEmoji) => {
            if (!isSessionActive || !sessionId) {
                return;
            }

            const remove = messageHasOwnReaction(msg.reactions, emoji);

            await waitMs(CHAT_ACTION_MENU_CLOSE_MS);
            setActionAnchor(null);

            try {
                if (remove) {
                    patchMessage(buildOptimisticReactionMessage(msg, emoji, true));
                    await realtimeRemoveReaction(sessionId, msg.id, wsConnected);
                } else {
                    patchMessage(buildOptimisticReactionMessage(msg, emoji, false));
                    await realtimeSetReaction(sessionId, msg.id, emoji, wsConnected);

                    const origin = await waitForReactionBurstAnchor(msg.id);
                    if (origin) {
                        setReactionBursts((prev) => [
                            ...prev,
                            {
                                id: `${msg.id}-${Date.now()}`,
                                emoji,
                                x: origin.x,
                                y: origin.y,
                            },
                        ]);
                    }
                }

                void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            } catch {
                toast({ title: t('common.error'), variant: 'destructive' });
            }
        },
        [isSessionActive, sessionId, patchMessage, queryClient, toast, t, wsConnected],
    );

    const handleRemoveReaction = useCallback(
        async (msg: ChatBubbleMessage) => {
            if (!isSessionActive || !sessionId) return;
            try {
                const ownEmoji = msg.reactions?.find((row) => row.reacted ?? row.includes_me)
                    ?.emoji as ChatReactionEmoji | undefined;
                patchMessage(buildOptimisticReactionMessage(msg, ownEmoji ?? '👍', true));
                await realtimeRemoveReaction(sessionId, msg.id, wsConnected);
                void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            } catch {
                toast({ title: t('common.error'), variant: 'destructive' });
            }
        },
        [isSessionActive, sessionId, patchMessage, queryClient, toast, t, wsConnected],
    );

    const dismissBurst = useCallback((id: string) => {
        setReactionBursts((prev) => prev.filter((b) => b.id !== id));
    }, []);

    return {
        actionAnchor,
        setActionAnchor,
        reactionBursts,
        handleOpenActions,
        handleReactionPick,
        handleRemoveReaction,
        dismissBurst,
    };
}
