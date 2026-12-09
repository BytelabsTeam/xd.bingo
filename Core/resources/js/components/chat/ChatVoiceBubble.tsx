import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pause, Play } from 'lucide-react';
import { attachMediaDurationFix, formatMediaDuration, isValidMediaDuration } from '@/lib/media-duration';
import { cn } from '@/lib/utils';

interface ChatVoiceBubbleProps {
    mediaUrl: string;
    isOwn: boolean;
}

const BAR_COUNT = 32;

function buildWaveform(seed: string): number[] {
    let hash = 0;
    for (let i = 0; i < seed.length; i += 1) {
        hash = (hash * 31 + seed.charCodeAt(i)) >>> 0;
    }

    return Array.from({ length: BAR_COUNT }, (_, index) => {
        const value = Math.sin((hash % 997) + index * 1.37) * 0.5 + 0.5;
        return 0.28 + value * 0.72;
    });
}

export function ChatVoiceBubble({ mediaUrl, isOwn }: ChatVoiceBubbleProps) {
    const audioRef = useRef<HTMLAudioElement>(null);
    const [playing, setPlaying] = useState(false);
    const [currentTime, setCurrentTime] = useState(0);
    const [duration, setDuration] = useState(0);
    const bars = useMemo(() => buildWaveform(mediaUrl), [mediaUrl]);

    const progress = isValidMediaDuration(duration) ? currentTime / duration : 0;

    const toggle = useCallback(() => {
        const el = audioRef.current;
        if (!el) return;
        if (el.paused) {
            void el.play();
        } else {
            el.pause();
        }
    }, []);

    useEffect(() => {
        const el = audioRef.current;
        if (!el) return;

        const onPlay = () => setPlaying(true);
        const onPause = () => setPlaying(false);
        const onTime = () => setCurrentTime(el.currentTime);
        const detachDuration = attachMediaDurationFix(el, setDuration);

        el.addEventListener('play', onPlay);
        el.addEventListener('pause', onPause);
        el.addEventListener('timeupdate', onTime);

        return () => {
            el.removeEventListener('play', onPlay);
            el.removeEventListener('pause', onPause);
            el.removeEventListener('timeupdate', onTime);
            detachDuration();
        };
    }, [mediaUrl]);

    const displayTime = playing
        ? formatMediaDuration(currentTime)
        : formatMediaDuration(duration);

    return (
        <div className="flex min-w-[220px] items-center gap-2.5 py-1 pe-14">
            <button
                type="button"
                onClick={toggle}
                className={cn(
                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-transform active:scale-95',
                    isOwn ? 'bg-white/20 text-white' : 'bg-brand/12 text-brand',
                )}
                aria-label={playing ? 'Pause' : 'Play'}
            >
                {playing ? <Pause className="h-4 w-4" /> : <Play className="h-4 w-4 ms-0.5 fill-current" />}
            </button>

            <div className="min-w-0 flex-1">
                <div className="flex h-7 items-end gap-[2px]">
                    {bars.map((height, index) => {
                        const filled = (index + 1) / BAR_COUNT <= progress;

                        return (
                            <span
                                key={index}
                                className={cn(
                                    'w-[3px] rounded-full transition-colors duration-150',
                                    filled
                                        ? isOwn
                                            ? 'bg-white'
                                            : 'bg-brand'
                                        : isOwn
                                          ? 'bg-white/30'
                                          : 'bg-brand/25',
                                )}
                                style={{ height: `${Math.round(height * 100)}%` }}
                            />
                        );
                    })}
                </div>
                <p
                    className={cn(
                        'mt-1 text-[11px] font-medium tabular-nums',
                        isOwn ? 'text-white/75' : 'text-muted-foreground',
                    )}
                >
                    {displayTime}
                </p>
            </div>

            <audio ref={audioRef} src={mediaUrl} preload="metadata" className="hidden" />
        </div>
    );
}
