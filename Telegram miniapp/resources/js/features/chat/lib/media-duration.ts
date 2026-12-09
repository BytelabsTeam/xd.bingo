export function isValidMediaDuration(value: number): boolean {
    return Number.isFinite(value) && value > 0;
}

export function formatMediaDuration(seconds: number): string {
    if (!isValidMediaDuration(seconds)) {
        return '0:00';
    }

    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60);
    return `${mins}:${secs.toString().padStart(2, '0')}`;
}

/** Remaining time; when unplayed (progress 0) this equals total duration. */
export function formatRemainingMediaDuration(duration: number, progress: number): string {
    if (!isValidMediaDuration(duration)) {
        return '0:00';
    }

    return formatMediaDuration(Math.max(0, duration - progress));
}

/**
 * Probe duration from a blob: URL via Web Audio decode.
 * Useful when HTMLMediaElement reports Infinity/0 for WebM/Opus until play.
 */
export async function probeBlobMediaDuration(url: string): Promise<number | null> {
    if (!url.startsWith('blob:')) {
        return null;
    }

    try {
        const response = await fetch(url);
        const buffer = await response.arrayBuffer();
        const AudioCtx =
            window.AudioContext ??
            (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
        if (!AudioCtx) {
            return null;
        }

        const ctx = new AudioCtx();
        try {
            const decoded = await ctx.decodeAudioData(buffer.slice(0));
            return isValidMediaDuration(decoded.duration) ? decoded.duration : null;
        } finally {
            void ctx.close();
        }
    } catch {
        return null;
    }
}

export function attachMediaDurationFix(
    media: HTMLMediaElement,
    onDuration: (seconds: number) => void,
): () => void {
    let resolved = false;
    let fallbackDuration = 0;
    let probingBlob = false;
    let cancelled = false;
    /** True while we seek to the end to discover WebM/Opus duration. */
    let durationSeekPending = false;

    const emitDuration = (seconds?: number) => {
        if (resolved) {
            return;
        }

        const value = seconds ?? media.duration;
        if (isValidMediaDuration(value)) {
            resolved = true;
            onDuration(value);
        }
    };

    const restorePlaybackHead = () => {
        try {
            if (media.currentTime !== 0) {
                media.currentTime = 0;
            }
        } catch {
            // Ignore restore failures; duration is still usable.
        }
    };

    const tryInfinitySeek = () => {
        // Don't start a new probe seek once we already know the length (e.g. blob decode).
        if (resolved || durationSeekPending || media.duration !== Infinity) {
            return;
        }

        durationSeekPending = true;
        try {
            media.currentTime = 1e101;
        } catch {
            durationSeekPending = false;
            // Some WebViews reject the seek; blob probe / playback fallback handle it.
        }
    };

    const tryBlobProbe = () => {
        if (resolved || probingBlob || cancelled) {
            return;
        }

        const src = media.currentSrc || media.src;
        if (!src.startsWith('blob:')) {
            return;
        }

        probingBlob = true;
        void probeBlobMediaDuration(src).then((seconds) => {
            if (cancelled || resolved || seconds == null) {
                return;
            }
            emitDuration(seconds);
            // If a duration seek is still in flight, onSeeked will restore the head.
            // If the seek never started, ensure we are at 0.
            if (!durationSeekPending) {
                restorePlaybackHead();
            }
        });
    };

    const onReady = () => {
        emitDuration();
        tryInfinitySeek();
        if (!resolved) {
            tryBlobProbe();
        }
    };

    const onDurationChange = () => emitDuration();

    const onTimeUpdate = () => {
        // Only use playback position as a live fallback while duration is still unknown.
        // Skip while a duration-discovery seek is in flight so we don't publish the end
        // position as "duration" and leave the playhead stranded.
        if (durationSeekPending || resolved) {
            return;
        }
        if (!isValidMediaDuration(media.duration) && media.currentTime > fallbackDuration) {
            fallbackDuration = media.currentTime;
            onDuration(fallbackDuration);
        }
    };

    const onSeeked = () => {
        if (durationSeekPending) {
            durationSeekPending = false;
            // After seek-to-end: duration may become finite, or currentTime holds the length
            // while duration stays Infinity (classic WebM metadata gap).
            const discovered = isValidMediaDuration(media.duration)
                ? media.duration
                : media.currentTime > 0
                  ? media.currentTime
                  : null;
            // Always rewind — leaving the head at the end makes remaining time 0:00 and
            // would start playback at the end on first play.
            restorePlaybackHead();
            if (discovered != null) {
                emitDuration(discovered);
            }
            return;
        }

        emitDuration();
    };

    media.addEventListener('loadedmetadata', onReady);
    media.addEventListener('loadeddata', onReady);
    media.addEventListener('canplay', onReady);
    media.addEventListener('durationchange', onDurationChange);
    media.addEventListener('timeupdate', onTimeUpdate);
    media.addEventListener('seeked', onSeeked);

    emitDuration();
    tryInfinitySeek();
    if (!resolved) {
        tryBlobProbe();
    }

    return () => {
        cancelled = true;
        media.removeEventListener('loadedmetadata', onReady);
        media.removeEventListener('loadeddata', onReady);
        media.removeEventListener('canplay', onReady);
        media.removeEventListener('durationchange', onDurationChange);
        media.removeEventListener('timeupdate', onTimeUpdate);
        media.removeEventListener('seeked', onSeeked);
    };
}
