import { useCallback, useEffect, useRef, useState } from 'react';
import { Maximize, Minimize, Pause, Play, Volume2, VolumeX } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
    attachMediaDurationFix,
    formatMediaDuration,
    isValidMediaDuration,
} from '@/lib/media-duration';
import { cn } from '@/lib/utils';

interface ChatVideoPlayerProps {
    src: string;
    className?: string;
    countdownSeconds?: number | null;
    onCountdownEnd?: () => void;
    autoPlay?: boolean;
    showFullscreen?: boolean;
}

export function ChatVideoPlayer({
    src,
    className,
    countdownSeconds,
    onCountdownEnd,
    autoPlay = false,
    showFullscreen = true,
}: ChatVideoPlayerProps) {
    const { t } = useTranslation();
    const containerRef = useRef<HTMLDivElement>(null);
    const videoRef = useRef<HTMLVideoElement>(null);
    const [playing, setPlaying] = useState(false);
    const [muted, setMuted] = useState(autoPlay);
    const [progress, setProgress] = useState(0);
    const [duration, setDuration] = useState(0);
    const [currentTime, setCurrentTime] = useState(0);
    const [remaining, setRemaining] = useState<number | null>(countdownSeconds ?? null);
    const [isFullscreen, setIsFullscreen] = useState(false);

    useEffect(() => {
        setMuted(autoPlay);
    }, [autoPlay, src]);

    useEffect(() => {
        if (!autoPlay) return;
        const el = videoRef.current;
        if (!el) return;
        el.muted = true;
        void el.play().then(() => setPlaying(true)).catch(() => undefined);
    }, [autoPlay, src]);

    useEffect(() => {
        const el = videoRef.current;
        if (!el) return;

        const onTimeUpdate = () => {
            setCurrentTime(el.currentTime);
            if (isValidMediaDuration(el.duration)) {
                setProgress(el.currentTime / el.duration);
            }
        };

        const detachDuration = attachMediaDurationFix(el, setDuration);

        el.addEventListener('timeupdate', onTimeUpdate);

        return () => {
            el.removeEventListener('timeupdate', onTimeUpdate);
            detachDuration();
        };
    }, [src]);

    useEffect(() => {
        if (countdownSeconds == null) return;
        setRemaining(countdownSeconds);
        const timer = window.setInterval(() => {
            setRemaining((value) => {
                if (value == null || value <= 1) {
                    window.clearInterval(timer);
                    onCountdownEnd?.();
                    return 0;
                }
                return value - 1;
            });
        }, 1000);
        return () => window.clearInterval(timer);
    }, [countdownSeconds, onCountdownEnd]);

    useEffect(() => {
        const onFullscreenChange = () => {
            setIsFullscreen(document.fullscreenElement === containerRef.current);
        };

        document.addEventListener('fullscreenchange', onFullscreenChange);
        return () => document.removeEventListener('fullscreenchange', onFullscreenChange);
    }, []);

    const togglePlay = useCallback(() => {
        const el = videoRef.current;
        if (!el) return;
        if (el.paused) {
            void el.play();
            setPlaying(true);
        } else {
            el.pause();
            setPlaying(false);
        }
    }, []);

    const toggleFullscreen = useCallback(async () => {
        const container = containerRef.current;
        if (!container) return;

        try {
            if (document.fullscreenElement === container) {
                await document.exitFullscreen();
            } else {
                await container.requestFullscreen();
            }
        } catch {
            /* ignore */
        }
    }, []);

    const timeLabel = playing
        ? formatMediaDuration(currentTime)
        : formatMediaDuration(duration);

    return (
        <div
            ref={containerRef}
            className={cn('relative overflow-hidden rounded-[10px] bg-black', className)}
            onContextMenu={(e) => e.preventDefault()}
        >
            <video
                ref={videoRef}
                src={src}
                className="max-h-[80vh] w-full object-contain"
                playsInline
                preload="metadata"
                muted={muted}
                controlsList="nodownload noplaybackrate"
                disablePictureInPicture
                onPlay={() => setPlaying(true)}
                onPause={() => setPlaying(false)}
                onClick={togglePlay}
            />

            {remaining != null && remaining > 0 && (
                <div className="absolute start-2 top-2 rounded-full bg-black/60 px-2 py-0.5 text-xs text-white tabular-nums">
                    {remaining}s
                </div>
            )}

            <div className="absolute inset-x-0 bottom-0 flex items-center gap-2 bg-gradient-to-t from-black/70 to-transparent px-2 pb-2 pt-6">
                <button
                    type="button"
                    className="text-white"
                    onClick={togglePlay}
                    aria-label={playing ? t('chat.pauseVideo') : t('chat.playVideo')}
                >
                    {playing ? <Pause className="h-5 w-5" /> : <Play className="h-5 w-5" />}
                </button>
                <div className="h-1 min-w-0 flex-1 rounded-full bg-white/25">
                    <div
                        className="h-full rounded-full bg-white"
                        style={{ width: `${Math.min(100, progress * 100)}%` }}
                    />
                </div>
                <span className="text-[11px] text-white/80 tabular-nums">{timeLabel}</span>
                <button
                    type="button"
                    className="text-white"
                    onClick={() => {
                        const el = videoRef.current;
                        if (!el) return;
                        el.muted = !el.muted;
                        setMuted(el.muted);
                    }}
                    aria-label={muted ? t('chat.unmuteVideo') : t('chat.muteVideo')}
                >
                    {muted ? <VolumeX className="h-4 w-4" /> : <Volume2 className="h-4 w-4" />}
                </button>
                {showFullscreen ? (
                    <button
                        type="button"
                        className="text-white"
                        onClick={() => void toggleFullscreen()}
                        aria-label={isFullscreen ? t('chat.exitFullscreen') : t('chat.fullscreen')}
                    >
                        {isFullscreen ? (
                            <Minimize className="h-4 w-4" />
                        ) : (
                            <Maximize className="h-4 w-4" />
                        )}
                    </button>
                ) : null}
            </div>
        </div>
    );
}
