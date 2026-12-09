import { ChevronLeft, ChevronRight, Mic, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

interface ChatVoiceRecorderOverlayProps {
    active: boolean;
    durationMs: number;
    cancelProgress?: number;
}

function formatMs(ms: number): string {
    const totalSeconds = Math.floor(ms / 1000);
    const mins = Math.floor(totalSeconds / 60);
    const secs = totalSeconds % 60;
    return `${mins}:${secs.toString().padStart(2, '0')}`;
}

export function ChatVoiceRecorderOverlay({
    active,
    durationMs,
    cancelProgress = 0,
}: ChatVoiceRecorderOverlayProps) {
    const { t, i18n } = useTranslation();
    const isRtl = i18n.dir() === 'rtl';
    const cancelReady = cancelProgress > 0.35;
    const slidePx = Math.round(cancelProgress * 72);

    if (!active) {
        return null;
    }

    return (
        <div className="pointer-events-none absolute inset-x-0 bottom-full z-20 mb-2 px-3">
            <div className="chat-glass-surface overflow-hidden rounded-[22px] ring-1 ring-red-400/30 dark:ring-red-400/20">
                <div className="flex items-center gap-3 px-4 py-3">
                    <span
                        className={cn(
                            'flex h-11 w-11 shrink-0 items-center justify-center rounded-full transition-all duration-150',
                            cancelReady
                                ? 'scale-110 bg-red-500 text-white shadow-md shadow-red-500/30'
                                : 'bg-red-500/15 text-red-500',
                        )}
                    >
                        {cancelReady ? (
                            <Trash2 className="h-5 w-5" />
                        ) : (
                            <Mic className="h-5 w-5 animate-pulse" />
                        )}
                    </span>

                    <div className="min-w-0 flex-1">
                        <p className="text-sm font-medium text-foreground">
                            {cancelReady ? t('chat.releaseToCancel') : t('chat.recording')}
                        </p>
                        <div className="mt-2 flex items-center gap-2">
                            <span
                                className={cn(
                                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition-colors',
                                    cancelReady ? 'bg-red-500/20 text-red-500' : 'bg-muted text-muted-foreground',
                                )}
                            >
                                <Trash2 className="h-4 w-4" />
                            </span>

                            <div className="relative h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-muted">
                                <div
                                    className={cn(
                                        'absolute inset-y-0 rounded-full transition-all duration-75',
                                        cancelReady ? 'bg-red-500/70' : 'bg-brand/50',
                                        isRtl ? 'end-0' : 'start-0',
                                    )}
                                    style={{ width: `${Math.max(8, cancelProgress * 100)}%` }}
                                />
                            </div>

                            <span
                                className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand/15 text-brand transition-transform duration-75"
                                style={{
                                    transform: isRtl
                                        ? `translateX(${slidePx}px)`
                                        : `translateX(-${slidePx}px)`,
                                }}
                            >
                                <Mic className="h-4 w-4" />
                            </span>
                        </div>

                        <p className="mt-1.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                            {isRtl ? (
                                <ChevronRight className="h-3.5 w-3.5 shrink-0" />
                            ) : (
                                <ChevronLeft className="h-3.5 w-3.5 shrink-0" />
                            )}
                            {t('chat.slideToCancel')}
                        </p>
                    </div>

                    <span className="text-sm font-semibold tabular-nums text-foreground">
                        {formatMs(durationMs)}
                    </span>
                </div>
            </div>
        </div>
    );
}
