import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    getStoredChatWallpaper,
    setStoredChatWallpaper,
    WALLPAPER_UPDATED_EVENT,
    type ChatWallpaperSettings,
} from '@/lib/chat-wallpaper';
import { cn } from '@/lib/utils';

export function useChatWallpaper() {
    const [settings, setSettings] = useState<ChatWallpaperSettings>(getStoredChatWallpaper);

    useEffect(() => {
        const sync = () => setSettings(getStoredChatWallpaper());
        window.addEventListener(WALLPAPER_UPDATED_EVENT, sync);
        return () => window.removeEventListener(WALLPAPER_UPDATED_EVENT, sync);
    }, []);

    const update = useCallback((patch: Partial<ChatWallpaperSettings>) => {
        const next = { ...getStoredChatWallpaper(), ...patch };
        setStoredChatWallpaper(next);
        setSettings(next);
    }, []);

    const surfaceProps = useMemo(() => {
        const hasCustom = Boolean(settings.customImageDataUrl);

        return {
            className: cn('chat-wp-surface', hasCustom && 'chat-wp-surface--custom'),
            'data-chat-wp-pattern': hasCustom ? undefined : settings.pattern,
            'data-chat-wp-color': settings.color,
            style: hasCustom
                ? ({
                      backgroundImage: `url(${settings.customImageDataUrl})`,
                      backgroundSize: 'cover',
                      backgroundPosition: 'center',
                  } as const)
                : undefined,
        };
    }, [settings]);

    return { settings, update, surfaceProps };
}
