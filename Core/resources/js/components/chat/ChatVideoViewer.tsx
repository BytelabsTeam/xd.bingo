import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ChatVideoPlayer } from '@/components/chat/ChatVideoPlayer';
import { Button } from '@/components/ui/button';

interface ChatVideoViewerProps {
    open: boolean;
    src: string | null;
    onClose: () => void;
}

export function ChatVideoViewer({ open, src, onClose }: ChatVideoViewerProps) {
    const { t } = useTranslation();

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    if (!open || !src) {
        return null;
    }

    return createPortal(
        <div
            className="fixed inset-0 z-[300] flex flex-col bg-black/95"
            onContextMenu={(e) => e.preventDefault()}
        >
            <div className="flex items-center justify-between px-4 pb-2 pt-[max(0.75rem,env(safe-area-inset-top))]">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="text-white hover:bg-white/10"
                    onClick={onClose}
                    aria-label={t('common.close')}
                >
                    <X className="h-5 w-5" />
                </Button>
                <span className="w-10" />
            </div>

            <div className="flex min-h-0 flex-1 items-center justify-center px-3 pb-[env(safe-area-inset-bottom)]">
                <ChatVideoPlayer
                    src={src}
                    className="w-full max-w-3xl"
                    autoPlay
                    showFullscreen
                />
            </div>
        </div>,
        document.body,
    );
}
