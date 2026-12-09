import { useEffect, useRef, useState } from 'react';
import { Play } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatVideoThumbnailProps {
    src: string;
    onClick?: () => void;
    className?: string;
}

export function ChatVideoThumbnail({ src, onClick, className }: ChatVideoThumbnailProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const [aspectRatio, setAspectRatio] = useState<number | null>(null);
    const [playing, setPlaying] = useState(false);

    useEffect(() => {
        const video = videoRef.current;
        if (!video) return;

        video.muted = true;
        void video.play()
            .then(() => setPlaying(true))
            .catch(() => setPlaying(false));
    }, [src]);

    return (
        <button
            type="button"
            className={cn('relative block w-full overflow-hidden rounded-[10px] bg-black', className)}
            onClick={onClick}
        >
            <div
                className="w-full max-h-72"
                style={{ aspectRatio: aspectRatio ?? 16 / 9 }}
            >
                <video
                    ref={videoRef}
                    src={src}
                    className="h-full w-full object-contain"
                    muted
                    autoPlay
                    loop
                    playsInline
                    preload="metadata"
                    onLoadedMetadata={(event) => {
                        const video = event.currentTarget;
                        if (video.videoWidth > 0 && video.videoHeight > 0) {
                            setAspectRatio(video.videoWidth / video.videoHeight);
                        }
                    }}
                    onPlay={() => setPlaying(true)}
                    onPause={() => setPlaying(false)}
                />
            </div>

            {!playing ? (
                <span className="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/20">
                    <span className="flex h-12 w-12 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm">
                        <Play className="ms-0.5 h-6 w-6 fill-current" />
                    </span>
                </span>
            ) : null}
        </button>
    );
}
