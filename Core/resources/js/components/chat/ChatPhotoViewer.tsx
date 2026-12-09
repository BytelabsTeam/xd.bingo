import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Download, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface ChatPhotoViewerProps {
    open: boolean;
    src: string | null;
    allowSave?: boolean;
    onClose: () => void;
}

export function ChatPhotoViewer({ open, src, allowSave = true, onClose }: ChatPhotoViewerProps) {
    const { t } = useTranslation();
    const [blobUrl, setBlobUrl] = useState<string | null>(null);
    const revokeRef = useRef<string | null>(null);

    useEffect(() => {
        if (!open || !src) {
            return;
        }

        let cancelled = false;

        void fetch(src)
            .then((res) => res.blob())
            .then((blob) => {
                if (cancelled) return;
                const url = URL.createObjectURL(blob);
                revokeRef.current = url;
                setBlobUrl(url);
            })
            .catch(() => {
                if (!cancelled) {
                    setBlobUrl(src);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [open, src]);

    useEffect(() => {
        if (!open) {
            if (revokeRef.current) {
                URL.revokeObjectURL(revokeRef.current);
                revokeRef.current = null;
            }
            setBlobUrl(null);
        }
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    const handleSave = useCallback(async () => {
        if (!blobUrl) return;
        try {
            const response = await fetch(blobUrl);
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = `photo-${Date.now()}.jpg`;
            anchor.click();
            URL.revokeObjectURL(url);
        } catch {
            /* ignore */
        }
    }, [blobUrl]);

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
                {allowSave ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="text-white hover:bg-white/10"
                        onClick={() => void handleSave()}
                    >
                        <Download className="me-2 h-4 w-4" />
                        {t('chat.saveToGallery')}
                    </Button>
                ) : (
                    <span className="w-10" />
                )}
            </div>

            <div
                className="flex min-h-0 flex-1 items-center justify-center px-2 pb-[env(safe-area-inset-bottom)]"
                onClick={onClose}
            >
                {blobUrl ? (
                    <img
                        src={blobUrl}
                        alt=""
                        draggable={false}
                        className={cn(
                            'max-h-full max-w-full select-none object-contain',
                            'touch-pan-x touch-pan-y',
                        )}
                        onClick={(e) => e.stopPropagation()}
                    />
                ) : (
                    <div className="h-8 w-8 animate-pulse rounded-full bg-white/20" />
                )}
            </div>
        </div>,
        document.body,
    );
}
