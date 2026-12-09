import { type ReactNode } from 'react';
import { useChatWallpaper } from '@/hooks/useChatWallpaper';
import { cn } from '@/lib/utils';

interface ChatWallpaperSurfaceProps {
    className?: string;
    children: ReactNode;
}

export function ChatWallpaperSurface({ className, children }: ChatWallpaperSurfaceProps) {
    const { surfaceProps } = useChatWallpaper();

    return (
        <div {...surfaceProps} className={cn(surfaceProps.className, className)}>
            {children}
        </div>
    );
}
