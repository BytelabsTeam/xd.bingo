import { useCallback, useRef, useState } from 'react';
import { chatApi } from '@/api/chat';
import {
    buildPendingMediaMessage,
    buildPendingTextMessage,
    deliverOutboundMessage,
} from '@/lib/chat-outbound-message';
import { resolveOutboundReplyFields, resolveStoredReplyFields } from '@/lib/chat-message-reply';
import { sendChatMessage, type SendChatMessagePayload } from '@/lib/realtime-commands';
import {
    createMediaPreviewUrl,
    inferMediaKind,
    revokeMediaPreviewUrl,
} from '@/lib/chat-media';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import type { ChatMessage, MediaKind, MediaViewMode } from '@/types/api';

type PendingMedia = {
    file: File;
    mediaKind: MediaKind;
    previewUrl: string | null;
};

export function useChatOutboundActions(params: {
    sessionId: number | null;
    memberId: number | undefined;
    isSessionActive: boolean;
    messages: ChatMessage[];
    wsConnected: boolean;
    enqueuePending: (message: ChatMessage) => void;
    patchMessage: (message: ChatMessage) => void;
    bindServerMessage: (clientMessageId: string, serverMessage: ChatMessage) => void;
    acknowledgeSent: (serverMessage: ChatMessage, clientMessageId?: string) => void;
    markFailed: (clientMessageId: string, error?: string | null) => void;
    markPending: (clientMessageId: string) => void;
    scrollToSentMessage: () => void;
    toast: (opts: { title: string; description?: string; variant?: 'destructive' }) => void;
    t: (key: string) => string;
    replyTo: ChatMessage | null;
    setReplyTo: (message: ChatMessage | null) => void;
    text: string;
    setText: (value: string) => void;
}) {
    const {
        sessionId,
        memberId,
        isSessionActive,
        messages,
        wsConnected,
        enqueuePending,
        patchMessage,
        bindServerMessage,
        acknowledgeSent,
        markFailed,
        markPending,
        scrollToSentMessage,
        toast,
        t,
        replyTo,
        setReplyTo,
        text,
        setText,
    } = params;

    const fileInputRef = useRef<HTMLInputElement>(null);
    const [pendingMedia, setPendingMedia] = useState<PendingMedia | null>(null);
    const [mediaCaption, setMediaCaption] = useState('');
    const [mediaViewMode, setMediaViewMode] = useState<MediaViewMode>('Normal');
    const [mediaViewDurationSeconds, setMediaViewDurationSeconds] = useState(5);

    const clearPendingMedia = useCallback(() => {
        setPendingMedia((current) => {
            revokeMediaPreviewUrl(current?.previewUrl ?? null);
            return null;
        });
        setMediaCaption('');
    }, []);

    const afterOutboundSuccess = useCallback(() => {
        // Delivery warnings are webhook-only after async persist (contract 2.13.0).
    }, []);

    const deliverWhenConnected = useCallback(
        (params: Parameters<typeof deliverOutboundMessage>[0]) => {
            if (!wsConnected) {
                return;
            }

            void deliverOutboundMessage(params);
        },
        [wsConnected],
    );

    const handleAttachClick = useCallback(() => {
        if (!isSessionActive || pendingMedia) {
            return;
        }
        fileInputRef.current?.click();
    }, [isSessionActive, pendingMedia]);

    const handleFileSelected = useCallback(
        (event: React.ChangeEvent<HTMLInputElement>) => {
            const file = event.target.files?.[0];
            event.target.value = '';

            if (!file || !sessionId || !isSessionActive || pendingMedia) {
                return;
            }

            const prefilledCaption = text.trim();
            setText('');
            setMediaCaption(prefilledCaption);
            setMediaViewMode('Normal');
            setMediaViewDurationSeconds(5);
            setPendingMedia({
                file,
                mediaKind: inferMediaKind(file),
                previewUrl: createMediaPreviewUrl(file),
            });
        },
        [sessionId, isSessionActive, pendingMedia, text, setText],
    );

    const handleMediaComposeCancel = useCallback(() => {
        const caption = mediaCaption;
        clearPendingMedia();
        if (caption) {
            setText(caption);
        }
    }, [mediaCaption, clearPendingMedia, setText]);

    const handleMediaComposeSend = useCallback(() => {
        if (!pendingMedia || !sessionId || !isSessionActive || !memberId) {
            return;
        }

        const { file, mediaKind, previewUrl } = pendingMedia;
        const caption = mediaCaption.trim();
        const savedReply = replyTo;
        const replyFields = resolveOutboundReplyFields(savedReply);
        const viewMode = mediaViewMode;
        const viewDuration = mediaViewDurationSeconds;

        const { clientMessageId, message: pendingMessage } = buildPendingMediaMessage({
            sessionId,
            senderId: memberId,
            mediaKind,
            mediaUrl: previewUrl ?? '',
            body: caption || null,
            replyTo: savedReply,
            allMessages: messages,
            mediaViewMode: viewMode,
            mediaViewDurationSeconds: viewMode === 'TimedCountdown' ? viewDuration : null,
        });

        clearPendingMedia();
        setReplyTo(null);
        enqueuePending(pendingMessage);
        scrollToSentMessage();

        void deliverWhenConnected({
            clientMessageId,
            wsConnected,
            localMessage: pendingMessage,
            bindServerMessage,
            acknowledgeSent,
            markFailed,
            onSuccess: afterOutboundSuccess,
            accept: async () => {
                const uploaded = await chatApi.uploadMedia(file, mediaKind);
                patchMessage({
                    ...pendingMessage,
                    media_ref: uploaded.media_ref,
                    thumbnail_url: uploaded.thumbnail_url ?? pendingMessage.thumbnail_url ?? null,
                });
                const payload: SendChatMessagePayload = {
                    content_type: 'Media',
                    body: caption || null,
                    media_ref: uploaded.media_ref,
                    media_kind: uploaded.media_kind,
                    client_message_id: clientMessageId,
                    ...replyFields,
                };
                if (viewMode !== 'Normal') {
                    payload.media_view_mode = viewMode;
                    if (viewMode === 'TimedCountdown') {
                        payload.media_view_duration_seconds = viewDuration;
                    }
                }
                await sendChatMessage(sessionId, payload, wsConnected);
            },
        });
    }, [
        pendingMedia,
        sessionId,
        isSessionActive,
        memberId,
        mediaCaption,
        replyTo,
        mediaViewMode,
        mediaViewDurationSeconds,
        messages,
        clearPendingMedia,
        setReplyTo,
        enqueuePending,
        patchMessage,
        scrollToSentMessage,
        deliverWhenConnected,
        wsConnected,
        bindServerMessage,
        acknowledgeSent,
        markFailed,
        afterOutboundSuccess,
    ]);

    const handleSend = useCallback(() => {
        const body = text.trim();
        if (!body || !sessionId || !isSessionActive || !memberId) return;

        const savedReply = replyTo;
        const replyFields = resolveOutboundReplyFields(savedReply);
        const { clientMessageId, message: pendingMessage } = buildPendingTextMessage({
            sessionId,
            senderId: memberId,
            body,
            replyTo: savedReply,
            allMessages: messages,
        });

        setText('');
        setReplyTo(null);
        enqueuePending(pendingMessage);
        scrollToSentMessage();

        void deliverWhenConnected({
            clientMessageId,
            wsConnected,
            localMessage: pendingMessage,
            bindServerMessage,
            acknowledgeSent,
            markFailed,
            onSuccess: afterOutboundSuccess,
            accept: () =>
                sendChatMessage(
                    sessionId,
                    {
                        content_type: 'Text',
                        body,
                        client_message_id: clientMessageId,
                        ...replyFields,
                    },
                    wsConnected,
                ),
        });
    }, [
        text,
        sessionId,
        isSessionActive,
        memberId,
        replyTo,
        messages,
        setText,
        setReplyTo,
        enqueuePending,
        scrollToSentMessage,
        deliverWhenConnected,
        wsConnected,
        bindServerMessage,
        acknowledgeSent,
        markFailed,
        afterOutboundSuccess,
    ]);

    const handleRetryFailed = useCallback(
        async (msg: ChatBubbleMessage) => {
            if (!sessionId || !memberId || msg.send_status !== 'failed' || !msg.client_message_id) {
                return;
            }

            const full = messages.find((m) => m.client_message_id === msg.client_message_id);
            if (!full) {
                return;
            }

            const clientMessageId = full.client_message_id;
            if (!clientMessageId) {
                return;
            }
            markPending(clientMessageId);

            const storedReply = resolveStoredReplyFields(full);

            await deliverWhenConnected({
                clientMessageId,
                wsConnected,
                localMessage: full,
                bindServerMessage,
                acknowledgeSent,
                markFailed,
                onSuccess: afterOutboundSuccess,
                accept: async () => {
                    if (full.content_type === 'Media' && full.media_ref && full.media_kind) {
                        const payload: SendChatMessagePayload = {
                            content_type: 'Media',
                            body: full.body ?? null,
                            media_ref: full.media_ref,
                            media_kind: full.media_kind,
                            client_message_id: clientMessageId,
                            ...storedReply,
                        };
                        if (full.media_view_mode && full.media_view_mode !== 'Normal') {
                            payload.media_view_mode = full.media_view_mode;
                            payload.media_view_duration_seconds =
                                full.media_view_duration_seconds ?? null;
                        }
                        await sendChatMessage(sessionId, payload, wsConnected);
                        return;
                    }

                    await sendChatMessage(
                        sessionId,
                        {
                            content_type: 'Text',
                            body: full.body ?? '',
                            client_message_id: clientMessageId,
                            ...storedReply,
                        },
                        wsConnected,
                    );
                },
            });
        },
        [
            sessionId,
            memberId,
            messages,
            markPending,
            deliverWhenConnected,
            wsConnected,
            bindServerMessage,
            acknowledgeSent,
            markFailed,
            afterOutboundSuccess,
        ],
    );

    const sendVoiceFile = useCallback(
        async (file: File) => {
            if (!sessionId || !isSessionActive || !memberId) return;

            const savedReply = replyTo;
            const replyFields = resolveOutboundReplyFields(savedReply);
            const previewUrl = createMediaPreviewUrl(file);
            const { clientMessageId, message: pendingMessage } = buildPendingMediaMessage({
                sessionId,
                senderId: memberId,
                mediaKind: 'Voice',
                mediaUrl: previewUrl ?? '',
                replyTo: savedReply,
                allMessages: messages,
            });

            setReplyTo(null);
            enqueuePending(pendingMessage);
            scrollToSentMessage();

            await deliverWhenConnected({
                clientMessageId,
                wsConnected,
                localMessage: pendingMessage,
                bindServerMessage,
                acknowledgeSent,
                markFailed,
                onSuccess: () => {
                    revokeMediaPreviewUrl(previewUrl);
                    afterOutboundSuccess();
                },
                accept: async () => {
                    const uploaded = await chatApi.uploadMedia(file, 'Voice');
                    await sendChatMessage(
                        sessionId,
                        {
                            content_type: 'Media',
                            media_ref: uploaded.media_ref,
                            media_kind: 'Voice',
                            client_message_id: clientMessageId,
                            ...replyFields,
                        },
                        wsConnected,
                    );
                },
            });
        },
        [
            sessionId,
            isSessionActive,
            memberId,
            replyTo,
            messages,
            setReplyTo,
            enqueuePending,
            scrollToSentMessage,
            deliverWhenConnected,
            wsConnected,
            bindServerMessage,
            acknowledgeSent,
            markFailed,
            afterOutboundSuccess,
        ],
    );

    return {
        fileInputRef,
        pendingMedia,
        mediaCaption,
        setMediaCaption,
        mediaViewMode,
        setMediaViewMode,
        mediaViewDurationSeconds,
        setMediaViewDurationSeconds,
        clearPendingMedia,
        handleAttachClick,
        handleFileSelected,
        handleMediaComposeCancel,
        handleMediaComposeSend,
        handleSend,
        handleRetryFailed,
        sendVoiceFile,
    };
}
