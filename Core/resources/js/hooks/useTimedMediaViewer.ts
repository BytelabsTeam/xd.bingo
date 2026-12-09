import { useCallback, useEffect, useState } from 'react';
import { closeMediaView, openMediaView } from '@/lib/realtime-commands';
import type { ChatMessage, MediaKind } from '@/types/api';

interface ActiveTimedView {
    messageId: number;
    mediaKind: MediaKind;
    mediaUrl: string;
    durationSeconds: number | null;
    viewOnce: boolean;
    openedAt: number;
}

interface UseTimedMediaViewerOptions {
    sessionId: number | null;
    wsConnected: boolean;
    onMessagePatch: (message: ChatMessage) => void;
    onExpired?: (message: ChatMessage) => void;
    onOpenFailed?: (messageId: number) => void;
}

export function useTimedMediaViewer({
    sessionId,
    wsConnected,
    onMessagePatch,
    onExpired,
    onOpenFailed,
}: UseTimedMediaViewerOptions) {
    const [photoViewer, setPhotoViewer] = useState<ActiveTimedView | null>(null);
    const [videoViewer, setVideoViewer] = useState<ActiveTimedView | null>(null);
    const [openingMessageId, setOpeningMessageId] = useState<number | null>(null);

    const launchViewer = useCallback((message: ChatMessage) => {
        if (!message.media_kind || !message.media_url) {
            return false;
        }

        const view: ActiveTimedView = {
            messageId: message.id,
            mediaKind: message.media_kind,
            mediaUrl: message.media_url,
            durationSeconds: message.media_view_duration_seconds ?? null,
            viewOnce: message.media_view_mode === 'ViewOnce',
            openedAt: Date.now(),
        };

        if (message.media_kind === 'Video') {
            setVideoViewer(view);
        } else if (message.media_kind === 'Image') {
            setPhotoViewer(view);
        } else {
            return false;
        }

        return true;
    }, []);

    const closePhoto = useCallback(async () => {
        if (!photoViewer || !sessionId) {
            setPhotoViewer(null);
            return;
        }

        const elapsedMs = Date.now() - photoViewer.openedAt;

        if (wsConnected) {
            try {
                const updated = await closeMediaView(
                    sessionId,
                    photoViewer.messageId,
                    elapsedMs,
                    wsConnected,
                );
                onMessagePatch(updated);
                if (updated.media_state === 'expired') {
                    onExpired?.(updated);
                }
            } catch {
                // Viewer closes locally even when WS is unavailable.
            }
        }

        setPhotoViewer(null);
    }, [onExpired, onMessagePatch, photoViewer, sessionId, wsConnected]);

    const closeVideo = useCallback(async () => {
        if (!videoViewer || !sessionId) {
            setVideoViewer(null);
            return;
        }

        const elapsedMs = Date.now() - videoViewer.openedAt;

        if (wsConnected) {
            try {
                const updated = await closeMediaView(
                    sessionId,
                    videoViewer.messageId,
                    elapsedMs,
                    wsConnected,
                );
                onMessagePatch(updated);
                if (updated.media_state === 'expired') {
                    onExpired?.(updated);
                }
            } catch {
                // Viewer closes locally even when WS is unavailable.
            }
        }

        setVideoViewer(null);
    }, [onExpired, onMessagePatch, sessionId, videoViewer, wsConnected]);

    const openTimedMedia = useCallback(
        async (message: ChatMessage) => {
            if (!sessionId || !message.media_kind || openingMessageId != null) {
                return;
            }

            if (!wsConnected) {
                onOpenFailed?.(message.id);
                return;
            }

            if (message.media_state === 'expired') {
                onExpired?.(message);
                return;
            }

            setOpeningMessageId(message.id);

            try {
                const updated = await openMediaView(sessionId, message.id, wsConnected);
                onMessagePatch(updated);

                if (updated.media_state === 'expired') {
                    onExpired?.(updated);
                    return;
                }

                if (!launchViewer(updated)) {
                    onOpenFailed?.(message.id);
                }
            } catch {
                onOpenFailed?.(message.id);
            } finally {
                setOpeningMessageId(null);
            }
        },
        [
            launchViewer,
            onExpired,
            onMessagePatch,
            onOpenFailed,
            openingMessageId,
            sessionId,
            wsConnected,
        ],
    );

    useEffect(() => {
        if (!photoViewer?.durationSeconds) return;
        const timer = window.setTimeout(() => {
            void closePhoto();
        }, photoViewer.durationSeconds * 1000);
        return () => window.clearTimeout(timer);
    }, [closePhoto, photoViewer]);

    return {
        photoViewer,
        videoViewer,
        openingMessageId,
        openTimedMedia,
        closePhoto,
        closeVideo,
    };
}
