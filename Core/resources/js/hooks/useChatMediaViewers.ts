import { useCallback, useState } from 'react';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import type { ChatMessage } from '@/types/api';
import type { useTimedMediaViewer } from '@/hooks/useTimedMediaViewer';

function resolveFullMediaUrl(msg: ChatBubbleMessage): string | null {
    return msg.media_url ?? null;
}

export function useChatMediaViewers(params: {
    messages: ChatMessage[];
    timedMedia: ReturnType<typeof useTimedMediaViewer>;
}) {
    const { messages, timedMedia } = params;

    const [activePhoto, setActivePhoto] = useState<{ url: string; allowSave: boolean } | null>(
        null,
    );
    const [activeVideo, setActiveVideo] = useState<string | null>(null);

    const handleOpenTimedMedia = useCallback(
        (msg: ChatBubbleMessage) => {
            const full = messages.find((m) => m.id === msg.id);
            if (full) {
                void timedMedia.openTimedMedia(full);
            }
        },
        [messages, timedMedia],
    );

    const handleOpenPhoto = useCallback((msg: ChatBubbleMessage) => {
        const url = resolveFullMediaUrl(msg);
        if (!url) return;
        const restricted =
            msg.media_view_mode && msg.media_view_mode !== 'Normal' && !msg.isOwn;
        setActivePhoto({
            url,
            allowSave: !restricted,
        });
    }, []);

    const handleOpenVideo = useCallback((msg: ChatBubbleMessage) => {
        const url = resolveFullMediaUrl(msg);
        if (!url) return;
        setActiveVideo(url);
    }, []);

    return {
        activePhoto,
        setActivePhoto,
        activeVideo,
        setActiveVideo,
        handleOpenTimedMedia,
        handleOpenPhoto,
        handleOpenVideo,
    };
}
