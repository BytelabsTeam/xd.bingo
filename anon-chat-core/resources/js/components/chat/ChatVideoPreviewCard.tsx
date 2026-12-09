import { Film, Loader2, Play } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

interface ChatVideoPreviewCardProps {
    mediaUrl?: string | null;
    mediaRef?: string | null;
    onClick?: () => void;
}

export function ChatVideoPreviewCard({ mediaUrl, mediaRef, onClick }: ChatVideoPreviewCardProps) {
    const { t } = useTranslation();
    const waiting = Boolean(mediaRef) && !mediaUrl;
    const ready = Boolean(mediaUrl);

    return (
        <button
            type="button"
            className="relative block w-full touch-manipulation"
            onClick={onClick}
            aria-label={t('chat.mediaLoadingVideo')}
        >
            <div
                className={cn(
                    'relative flex aspect-video max-h-72 w-full items-center justify-center overflow-hidden rounded-[10px]',
                    waiting
                        ? 'bg-muted/50'
                        : 'bg-gradient-to-br from-brand/15 via-muted/70 to-brand/10',
                )}
            >
                {waiting ? (
                    <>
                        <Skeleton className="absolute inset-0 rounded-[10px]" />
                        <Film className="relative z-10 h-10 w-10 text-muted-foreground/70" />
                        <span className="pointer-events-none absolute end-2 top-2 flex h-7 w-7 items-center justify-center rounded-full bg-black/50 text-white backdrop-blur-sm">
                            <Loader2 className="h-4 w-4 animate-spin" />
                        </span>
                    </>
                ) : null}

                {ready ? (
                    <>
                        <Film className="h-10 w-10 text-muted-foreground/60" />
                        <span className="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/10">
                            <span className="flex h-12 w-12 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm">
                                <Play className="ms-0.5 h-6 w-6 fill-current" />
                            </span>
                        </span>
                    </>
                ) : null}
            </div>
        </button>
    );
}
