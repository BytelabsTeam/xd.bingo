import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useRegisterBackLayer } from '@/platform/telegram/useTelegramBackLayers';
import { cancelMediaDownload, hydrateMediaFromCache, startMediaDownload } from '../controllers/chatController';
import { useMediaDownloadStore, type MediaDownloadStatus } from '../state/mediaDownloadStore';
import {
    attachMediaDurationFix,
    formatRemainingMediaDuration,
    isValidMediaDuration,
} from '../lib/media-duration';
import type { ChatMessage, MediaKind } from '../types';

interface MediaContentProps {
    message: ChatMessage;
    isMine: boolean;
    onOpenTimed: (message: ChatMessage) => void;
    onMediaLoadError?: (message: ChatMessage) => void;
}

// Chunkier static waveform — hard bars fit the brutal chat look better than
// a soft Telegram-style ribbon (real per-message amplitude isn't available).
const WAVE_BARS = [
    8, 14, 22, 12, 28, 18, 10, 26, 16, 24, 11, 20, 30, 14, 9, 22, 17, 27, 12, 8, 21, 15, 25, 10, 18, 13,
];

function IconDownload() {
    return (
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M12 3v12" />
            <path d="m7 10 5 5 5-5" />
            <path d="M5 21h14" />
        </svg>
    );
}

function IconStop() {
    return (
        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true">
            <rect x="6" y="6" width="12" height="12" rx="2.5" />
        </svg>
    );
}

function IconRetry() {
    return (
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 1 1-3-6.7" />
            <path d="M21 4v5h-5" />
        </svg>
    );
}

function IconPlay() {
    return (
        <svg className="chat-voice__icon" viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true">
            <path d="M8 5.5v13l11-6.5z" />
        </svg>
    );
}

function IconPause() {
    return (
        <svg className="chat-voice__icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">
            <rect x="6" y="5" width="4.5" height="14" rx="1" />
            <rect x="13.5" y="5" width="4.5" height="14" rx="1" />
        </svg>
    );
}

/**
 * Circular download control: an idle download arrow, a live progress ring with a
 * stop button while transferring, or a retry glyph on failure. The ring reflects
 * real byte-progress; a length-less stream spins instead.
 */
function DownloadRing({
    status,
    progress,
    small,
    onStart,
    onCancel,
}: {
    status: MediaDownloadStatus;
    progress: number;
    small?: boolean;
    onStart: () => void;
    onCancel: () => void;
}) {
    const loading = status === 'loading';
    const indeterminate = loading && progress <= 0;
    const R = 21;
    const C = 2 * Math.PI * R;

    const handleClick = () => {
        if (loading) {
            onCancel();
        } else {
            onStart();
        }
    };

    return (
        <button
            type="button"
            className={`chat-dl-ring is-${status}${small ? ' is-small' : ''}${indeterminate ? ' is-indeterminate' : ''}`}
            onClick={(e) => {
                e.stopPropagation();
                handleClick();
            }}
            aria-label={loading ? 'لغو دانلود' : status === 'error' ? 'تلاش مجدد' : 'دانلود'}
        >
            {loading ? (
                <svg className="chat-dl-ring__svg" viewBox="0 0 48 48" aria-hidden="true">
                    <circle className="chat-dl-ring__track" cx="24" cy="24" r={R} />
                    <circle
                        className="chat-dl-ring__bar"
                        cx="24"
                        cy="24"
                        r={R}
                        strokeDasharray={C}
                        strokeDashoffset={indeterminate ? C * 0.72 : C * (1 - Math.min(1, progress))}
                    />
                </svg>
            ) : null}
            <span className="chat-dl-ring__icon">
                {loading ? <IconStop /> : status === 'error' ? <IconRetry /> : <IconDownload />}
            </span>
        </button>
    );
}

const KIND_LABEL: Record<MediaKind, string> = {
    Image: 'عکس',
    Video: 'ویدیو',
    Voice: 'پیام صوتی',
    Document: 'فایل',
};

/** Frosted, un-downloaded photo/video preview with a centered download control. */
function VisualPlaceholder({
    kind,
    status,
    progress,
    thumbnailUrl,
    onStart,
    onCancel,
}: {
    kind: MediaKind;
    status: MediaDownloadStatus;
    progress: number;
    thumbnailUrl?: string | null;
    onStart: () => void;
    onCancel: () => void;
}) {
    const pct = status === 'loading' && progress > 0 ? Math.round(progress * 100) : null;
    return (
        <div className={`chat-media-placeholder chat-media-placeholder--${kind === 'Video' ? 'video' : 'image'}`}>
            {thumbnailUrl ? (
                <img className="chat-media-placeholder__thumb" src={thumbnailUrl} alt="" aria-hidden="true" />
            ) : (
                <div className="chat-media-placeholder__blur" aria-hidden="true" />
            )}
            <div className="chat-media-placeholder__center">
                <DownloadRing status={status} progress={progress} onStart={onStart} onCancel={onCancel} />
            </div>
            <span className="chat-media-placeholder__label">
                {status === 'error' ? 'دانلود ناموفق — دوباره تلاش کنید' : pct != null ? `${pct}٪` : KIND_LABEL[kind]}
            </span>
        </div>
    );
}

/** Voice note whose play button doubles as the download control until fetched. */
function VoicePlaceholder({
    status,
    progress,
    onStart,
    onCancel,
}: {
    status: MediaDownloadStatus;
    progress: number;
    onStart: () => void;
    onCancel: () => void;
}) {
    return (
        <div className="chat-voice chat-voice--locked">
            <DownloadRing status={status} progress={progress} small onStart={onStart} onCancel={onCancel} />
            <div className="chat-voice__wave" aria-hidden="true">
                <span className="chat-voice__wave-track">
                    {WAVE_BARS.map((h, i) => (
                        <span key={i} className="chat-voice__wbar" style={{ height: `${h}px` }} />
                    ))}
                </span>
            </div>
            <span className="chat-voice__time">
                {status === 'loading' && progress > 0 ? `${Math.round(progress * 100)}٪` : 'صوتی'}
            </span>
        </div>
    );
}

/** Document row whose leading control downloads on tap. */
function DocPlaceholder({
    label,
    status,
    progress,
    onStart,
    onCancel,
}: {
    label: string;
    status: MediaDownloadStatus;
    progress: number;
    onStart: () => void;
    onCancel: () => void;
}) {
    return (
        <div className="chat-media-doc chat-media-doc--locked">
            <DownloadRing status={status} progress={progress} small onStart={onStart} onCancel={onCancel} />
            <span className="chat-media-doc__name">{label}</span>
        </div>
    );
}

function VoiceBubble({
    url,
    autoPlay,
    messageId,
    onError,
}: {
    url: string;
    autoPlay?: boolean;
    messageId?: number | null;
    onError?: () => void;
}) {
    const audioRef = useRef<HTMLAudioElement | null>(null);
    const waveRef = useRef<HTMLButtonElement | null>(null);
    const durationRef = useRef(0);
    const [playing, setPlaying] = useState(false);
    const [progress, setProgress] = useState(0);
    const [duration, setDuration] = useState(0);

    durationRef.current = duration;

    const paintWaveProgress = (time: number) => {
        const d = durationRef.current;
        const ratio = isValidMediaDuration(d) ? Math.min(1, Math.max(0, time / d)) : 0;
        waveRef.current?.style.setProperty('--voice-progress', String(ratio));
    };

    // When the user tapped download to hear a voice note, play it as soon as the
    // audio is ready — the initiating tap satisfies the autoplay gesture.
    // Cache hydrate must NOT set autoPlay (opening a chat would start every voice).
    useEffect(() => {
        if (!autoPlay) {
            return;
        }
        audioRef.current?.play().catch(() => {});
        if (messageId != null && messageId > 0) {
            useMediaDownloadStore.getState().setEntry(messageId, { playOnReady: false });
        }
    }, [autoPlay, messageId]);

    useEffect(() => {
        const el = audioRef.current;
        if (!el) {
            return;
        }

        return attachMediaDurationFix(el, setDuration);
    }, [url]);

    // Drive the fill with rAF + a CSS var (no per-frame React render). Label ~10Hz.
    useEffect(() => {
        if (!playing) {
            return;
        }
        let raf = 0;
        let lastLabel = 0;
        const tick = (now: number) => {
            const audio = audioRef.current;
            if (audio && !audio.paused) {
                paintWaveProgress(audio.currentTime);
                if (now - lastLabel >= 100) {
                    lastLabel = now;
                    setProgress(audio.currentTime);
                }
            }
            raf = requestAnimationFrame(tick);
        };
        raf = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(raf);
    }, [playing]);

    useEffect(() => {
        paintWaveProgress(progress);
    }, [duration, progress]);

    const toggle = () => {
        const audio = audioRef.current;
        if (!audio) {
            return;
        }
        if (playing) {
            audio.pause();
        } else {
            void audio.play();
        }
    };

    const seekFromWave = (clientX: number, target: HTMLElement) => {
        const audio = audioRef.current;
        if (!audio || !isValidMediaDuration(duration)) {
            return;
        }
        const rect = target.getBoundingClientRect();
        if (rect.width <= 0) {
            return;
        }
        const nextRatio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
        const nextTime = nextRatio * duration;
        audio.currentTime = nextTime;
        paintWaveProgress(nextTime);
        setProgress(nextTime);
    };

    const bars = WAVE_BARS.map((h, i) => (
        <span key={i} className="chat-voice__wbar" style={{ height: `${h}px` }} />
    ));

    return (
        <div className={`chat-voice${playing ? ' is-playing' : ''}`}>
            <button
                type="button"
                className="chat-voice__btn"
                onClick={toggle}
                aria-label={playing ? 'توقف' : 'پخش'}
            >
                {playing ? <IconPause /> : <IconPlay />}
            </button>
            <button
                ref={waveRef}
                type="button"
                className="chat-voice__wave"
                aria-label="جابجایی در پیام صوتی"
                onClick={(e) => seekFromWave(e.clientX, e.currentTarget)}
            >
                <span className="chat-voice__wave-track" aria-hidden="true">
                    {bars}
                </span>
                <span className="chat-voice__wave-fill" aria-hidden="true">
                    {bars}
                </span>
            </button>
            <span className="chat-voice__time">
                {formatRemainingMediaDuration(duration, progress)}
            </span>
            <audio
                ref={audioRef}
                src={url}
                preload="metadata"
                onPlay={() => setPlaying(true)}
                onPause={() => {
                    setPlaying(false);
                    const t = audioRef.current?.currentTime ?? 0;
                    paintWaveProgress(t);
                    setProgress(t < 0.05 ? 0 : t);
                }}
                onEnded={() => {
                    setPlaying(false);
                    paintWaveProgress(0);
                    setProgress(0);
                }}
                onError={onError}
            />
        </div>
    );
}

function InlineImage({ url, alt, onError }: { url: string; alt: string; onError?: () => void }) {
    const [fullscreen, setFullscreen] = useState(false);

    useRegisterBackLayer(fullscreen, () => setFullscreen(false));

    return (
        <>
            {/* Tap the in-chat thumbnail to view the full image. */}
            <img
                className="chat-media-img"
                src={url}
                alt={alt}
                loading="lazy"
                onClick={() => setFullscreen(true)}
                onError={onError}
            />
            {/* Portal out of the message row — fixed + z-index is trapped by .chat-row__slide. */}
            {fullscreen
                ? createPortal(
                    <div className="chat-image-fullscreen" onClick={() => setFullscreen(false)}>
                        <img src={url} alt={alt} onClick={(e) => e.stopPropagation()} onError={onError} />
                    </div>,
                    document.body,
                )
                : null}
        </>
    );
}

function InlineVideo({ url, onError }: { url: string; onError?: () => void }) {
    const [fullscreen, setFullscreen] = useState(false);

    useRegisterBackLayer(fullscreen, () => setFullscreen(false));

    return (
        <>
            {/* In-chat: silent, looping, no controls — tap to expand with sound. */}
            <video
                className="chat-media-video"
                src={url}
                muted
                loop
                autoPlay
                playsInline
                onClick={() => setFullscreen(true)}
                onError={onError}
            />
            {fullscreen
                ? createPortal(
                    <div className="chat-video-fullscreen" onClick={() => setFullscreen(false)}>
                        <video src={url} controls autoPlay playsInline onClick={(e) => e.stopPropagation()} onError={onError} />
                    </div>,
                    document.body,
                )
                : null}
        </>
    );
}

export function MediaContent({ message, isMine, onOpenTimed, onMediaLoadError }: MediaContentProps) {
    const kind = message.media_kind;
    const restricted = message.media_view_mode && message.media_view_mode !== 'Normal';
    const expired = message.media_state === 'expired';

    const download = useMediaDownloadStore((s) =>
        message.id != null && message.id > 0 ? s.entries[message.id] : undefined,
    );

    // Own media that somehow hasn't resolved a URL yet (rare race before the list
    // enrichment fills it in): auto-fetch so the sender always sees their file
    // without a manual tap — the download gating is only for incoming media.
    const ownUrl = isMine ? message.media_url ?? undefined : undefined;
    const needsOwnAutoFetch =
        isMine &&
        !message.media_url &&
        message.id != null &&
        message.id > 0 &&
        Boolean(message.media_ref) &&
        !restricted &&
        (!download || download.status === 'idle' || download.status === 'error');

    // Incoming media that was already downloaded once is served from the
    // persistent IndexedDB cache with no tap and no network (offline-capable).
    const needsCacheHydrate =
        !isMine &&
        !restricted &&
        message.id != null &&
        message.id > 0 &&
        Boolean(message.media_ref) &&
        (!download || download.status === 'idle');

    useEffect(() => {
        if (needsOwnAutoFetch) {
            void startMediaDownload(message);
        } else if (needsCacheHydrate) {
            void hydrateMediaFromCache(message);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [needsOwnAutoFetch, needsCacheHydrate, message.id]);

    // Timed / view-once media keeps its own open-on-tap flow (unaffected by the
    // tap-to-download gating for normal media).
    if (restricted) {
        const label =
            message.media_view_mode === 'ViewOnce'
                ? expired
                    ? 'عکس مشاهده شد'
                    : 'عکس یک‌بارمصرف — برای دیدن لمس کنید'
                : expired
                  ? 'منقضی شد'
                  : `عکس تایم‌دار (${message.media_view_duration_seconds ?? 10} ثانیه)`;
        return (
            <button
                type="button"
                className={`chat-media-timed${expired ? ' is-expired' : ''}`}
                disabled={expired}
                onClick={() => !expired && onOpenTimed(message)}
            >
                <span>{expired ? '🔒' : '🔥'}</span>
                <span>{label}</span>
            </button>
        );
    }

    const readyUrl = ownUrl ?? (download?.status === 'done' ? download.url : undefined);
    const status: MediaDownloadStatus = needsOwnAutoFetch ? 'loading' : download?.status ?? 'idle';
    const progress = download?.progress ?? 0;
    const start = () => void startMediaDownload(message);
    const cancel = () => {
        if (message.id != null && message.id > 0) {
            cancelMediaDownload(message.id);
        }
    };

    // Not yet available locally → show the tap-to-download placeholder.
    if (!readyUrl) {
        if (kind === 'Voice') {
            return <VoicePlaceholder status={status} progress={progress} onStart={start} onCancel={cancel} />;
        }
        if (kind === 'Document' || !kind) {
            return (
                <DocPlaceholder
                    label={message.body || 'دانلود فایل'}
                    status={status}
                    progress={progress}
                    onStart={start}
                    onCancel={cancel}
                />
            );
        }
        return (
            <VisualPlaceholder
                kind={kind}
                status={status}
                progress={progress}
                thumbnailUrl={message.thumbnail_url}
                onStart={start}
                onCancel={cancel}
            />
        );
    }

    // Only own (signed-URL) media benefits from the stale-URL refresh; downloaded
    // blob URLs never 404.
    const handleLoadError = () => {
        if (!isMine || !ownUrl || ownUrl.startsWith('blob:') || !onMediaLoadError) {
            return;
        }
        onMediaLoadError(message);
    };

    // Only auto-play after an explicit tap-to-download — not when hydrating from cache.
    const voiceAutoPlay = !isMine && Boolean(download?.playOnReady);

    if (kind === 'Image') {
        return <InlineImage url={readyUrl} alt={message.body ?? 'image'} onError={handleLoadError} />;
    }
    if (kind === 'Video') {
        return <InlineVideo url={readyUrl} onError={handleLoadError} />;
    }
    if (kind === 'Voice') {
        return (
            <VoiceBubble
                url={readyUrl}
                autoPlay={voiceAutoPlay}
                messageId={message.id}
                onError={handleLoadError}
            />
        );
    }
    return (
        <a className="chat-media-doc" href={readyUrl} target="_blank" rel="noopener noreferrer">
            <span>📄</span>
            <span className="chat-media-doc__name">{message.body || 'دانلود فایل'}</span>
        </a>
    );
}
