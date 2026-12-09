import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Clock, Eye, FileText, Loader2, Mic } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { MediaKind, MediaViewMode } from '@/types/api';

const COUNTDOWN_PRESETS = [3, 5, 10, 30] as const;

interface ChatMediaComposeSheetProps {
    open: boolean;
    file: File | null;
    mediaKind: MediaKind | null;
    previewUrl: string | null;
    caption: string;
    mediaViewMode: MediaViewMode;
    mediaViewDurationSeconds: number;
    onCaptionChange: (value: string) => void;
    onMediaViewModeChange: (mode: MediaViewMode) => void;
    onMediaViewDurationChange: (seconds: number) => void;
    onSend: () => void;
    onCancel: () => void;
    sending?: boolean;
    replyPreview?: React.ReactNode;
}

export function ChatMediaComposeSheet({
    open,
    file,
    mediaKind,
    previewUrl,
    caption,
    mediaViewMode,
    mediaViewDurationSeconds,
    onCaptionChange,
    onMediaViewModeChange,
    onMediaViewDurationChange,
    onSend,
    onCancel,
    sending = false,
    replyPreview,
}: ChatMediaComposeSheetProps) {
    const { t } = useTranslation();
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const supportsTimedMode = mediaKind === 'Image' || mediaKind === 'Video';

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const el = textareaRef.current;
        if (!el) return;
        el.style.height = '0px';
        el.style.height = `${Math.min(el.scrollHeight, 132)}px`;
    }, [open, caption]);

    if (!open || !file || !mediaKind) return null;

    return createPortal(
        <div className="fixed inset-0 z-[200]">
            <button
                type="button"
                className="absolute inset-0 bg-black/45"
                aria-label={t('chat.cancelMedia')}
                onClick={onCancel}
                disabled={sending}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-md">
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="media-compose-title"
                    className={cn(
                        'relative bg-card shadow-2xl',
                        'rounded-t-[20px] p-4 pb-[max(1rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:p-6 sm:pb-6',
                    )}
                >
                    <h2 id="media-compose-title" className="text-lg font-semibold text-foreground">
                        {t('chat.mediaComposeTitle')}
                    </h2>

                    {replyPreview ? <div className="mt-3">{replyPreview}</div> : null}

                    <div className="mt-4 overflow-hidden rounded-xl bg-muted/50 ring-1 ring-border/60">
                        {mediaKind === 'Image' && previewUrl ? (
                            <img
                                src={previewUrl}
                                alt=""
                                className="max-h-56 w-full object-contain"
                            />
                        ) : mediaKind === 'Video' && previewUrl ? (
                            <video
                                src={previewUrl}
                                controls
                                className="max-h-56 w-full"
                                preload="metadata"
                            />
                        ) : (
                            <div className="flex items-center gap-3 px-4 py-6">
                                {mediaKind === 'Voice' ? (
                                    <Mic className="h-8 w-8 shrink-0 text-muted-foreground" />
                                ) : (
                                    <FileText className="h-8 w-8 shrink-0 text-muted-foreground" />
                                )}
                                <p className="min-w-0 truncate text-sm text-foreground">{file.name}</p>
                            </div>
                        )}
                    </div>

                    {supportsTimedMode ? (
                        <div className="mt-4 space-y-3">
                            <p className="text-sm font-medium text-foreground">{t('chat.mediaViewMode')}</p>
                            <div className="flex flex-wrap gap-2">
                                {(
                                    [
                                        ['Normal', t('chat.mediaViewNormal')],
                                        ['TimedCountdown', t('chat.mediaViewTimed')],
                                        ['ViewOnce', t('chat.mediaViewOnce')],
                                    ] as const
                                ).map(([mode, label]) => (
                                    <button
                                        key={mode}
                                        type="button"
                                        onClick={() => onMediaViewModeChange(mode)}
                                        className={cn(
                                            'rounded-full px-3 py-1.5 text-sm transition-colors',
                                            mediaViewMode === mode
                                                ? 'bg-brand text-white'
                                                : 'bg-muted text-foreground ring-1 ring-border',
                                        )}
                                    >
                                        {mode === 'TimedCountdown' ? (
                                            <span className="inline-flex items-center gap-1">
                                                <Clock className="h-3.5 w-3.5" />
                                                {label}
                                            </span>
                                        ) : mode === 'ViewOnce' ? (
                                            <span className="inline-flex items-center gap-1">
                                                <Eye className="h-3.5 w-3.5" />
                                                {label}
                                            </span>
                                        ) : (
                                            label
                                        )}
                                    </button>
                                ))}
                            </div>
                            {mediaViewMode === 'TimedCountdown' ? (
                                <div className="flex flex-wrap gap-2">
                                    {COUNTDOWN_PRESETS.map((seconds) => (
                                        <button
                                            key={seconds}
                                            type="button"
                                            onClick={() => onMediaViewDurationChange(seconds)}
                                            className={cn(
                                                'rounded-full px-3 py-1 text-sm tabular-nums',
                                                mediaViewDurationSeconds === seconds
                                                    ? 'bg-brand/15 text-brand ring-1 ring-brand/30'
                                                    : 'bg-muted text-muted-foreground ring-1 ring-border',
                                            )}
                                        >
                                            {seconds}s
                                        </button>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    ) : null}

                    <div
                        className={cn(
                            'chat-glass-surface mt-4 flex min-h-[44px] items-end rounded-[22px] px-4 py-2 ring-1 ring-white/25 dark:ring-white/10',
                        )}
                    >
                        <textarea
                            ref={textareaRef}
                            value={caption}
                            onChange={(e) => onCaptionChange(e.target.value)}
                            placeholder={t('chat.mediaCaptionPlaceholder')}
                            rows={1}
                            maxLength={5000}
                            disabled={sending}
                            className="max-h-[132px] min-h-[24px] w-full flex-1 resize-none bg-transparent text-[15px] leading-6 text-foreground outline-none placeholder:text-muted-foreground disabled:opacity-50"
                        />
                    </div>

                    <div className="mt-4 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={onCancel} disabled={sending}>
                            {t('chat.cancelMedia')}
                        </Button>
                        <Button onClick={onSend} disabled={sending}>
                            {sending ? (
                                <>
                                    <Loader2 className="me-2 h-4 w-4 animate-spin" />
                                    {t('chat.sending')}
                                </>
                            ) : (
                                t('chat.sendMedia')
                            )}
                        </Button>
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}
