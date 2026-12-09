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

export function attachMediaDurationFix(
    media: HTMLMediaElement,
    onDuration: (seconds: number) => void,
): () => void {
    let resolved = false;
    let fallbackDuration = 0;

    const emitDuration = () => {
        if (resolved) {
            return;
        }

        if (isValidMediaDuration(media.duration)) {
            resolved = true;
            onDuration(media.duration);
        }
    };

    const onLoadedMetadata = () => {
        emitDuration();
        if (media.duration === Infinity) {
            media.currentTime = 1e101;
        }
    };

    const onDurationChange = () => emitDuration();

    const onTimeUpdate = () => {
        if (!isValidMediaDuration(media.duration) && media.currentTime > fallbackDuration) {
            fallbackDuration = media.currentTime;
            onDuration(fallbackDuration);
        }
    };

    const onSeeked = () => {
        if (media.duration === Infinity && media.currentTime > 0) {
            const duration = media.currentTime;
            media.currentTime = 0;
            resolved = true;
            onDuration(duration);
            return;
        }

        emitDuration();
    };

    media.addEventListener('loadedmetadata', onLoadedMetadata);
    media.addEventListener('durationchange', onDurationChange);
    media.addEventListener('timeupdate', onTimeUpdate);
    media.addEventListener('seeked', onSeeked);

    emitDuration();

    return () => {
        media.removeEventListener('loadedmetadata', onLoadedMetadata);
        media.removeEventListener('durationchange', onDurationChange);
        media.removeEventListener('timeupdate', onTimeUpdate);
        media.removeEventListener('seeked', onSeeked);
    };
}
