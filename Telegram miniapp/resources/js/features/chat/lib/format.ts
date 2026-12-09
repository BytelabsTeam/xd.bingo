const timeFmt = new Intl.DateTimeFormat('fa-IR', { hour: '2-digit', minute: '2-digit' });
const dayFmt = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'long', year: 'numeric' });

export function formatTime(iso?: string | null): string {
    if (!iso) {
        return '';
    }
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? '' : timeFmt.format(d);
}

/** Compact relative age for brutal inbox rows (e.g. `1h`, `3d`). */
export function formatRelativeShort(iso?: string | null): string {
    if (!iso) {
        return '';
    }
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) {
        return '';
    }
    const diffSec = Math.max(0, Math.floor((Date.now() - d.getTime()) / 1000));
    if (diffSec < 60) {
        return `${Math.max(1, diffSec)}s`;
    }
    const diffMin = Math.floor(diffSec / 60);
    if (diffMin < 60) {
        return `${diffMin}m`;
    }
    const diffH = Math.floor(diffMin / 60);
    if (diffH < 24) {
        return `${diffH}h`;
    }
    const diffD = Math.floor(diffH / 24);
    if (diffD < 7) {
        return `${diffD}d`;
    }
    return formatTime(iso);
}

const shortDayFmt = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'long' });

export function formatDay(iso?: string | null): string {
    if (!iso) {
        return '';
    }
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) {
        return '';
    }
    const today = new Date();
    const yesterday = new Date();
    yesterday.setDate(today.getDate() - 1);

    const sameDay = (a: Date, b: Date) =>
        a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();

    if (sameDay(d, today)) {
        return 'امروز';
    }
    if (sameDay(d, yesterday)) {
        return 'دیروز';
    }
    // Same year → omit the year for a shorter Telegram-like pill.
    return d.getFullYear() === today.getFullYear() ? shortDayFmt.format(d) : dayFmt.format(d);
}

export function dayKey(iso?: string | null): string {
    if (!iso) {
        return '';
    }
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) {
        return '';
    }
    return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
}

export function formatDuration(seconds: number): string {
    const s = Math.max(0, Math.floor(seconds));
    const m = Math.floor(s / 60);
    const r = s % 60;
    return `${m}:${r.toString().padStart(2, '0')}`;
}

export const MAX_CHAT_MEDIA_BYTES = 50 * 1024 * 1024;

export function inferMediaKind(file: File): 'Image' | 'Voice' | 'Video' | 'Document' {
    if (file.type.startsWith('image/')) {
        return 'Image';
    }
    if (file.type.startsWith('video/')) {
        return 'Video';
    }
    if (file.type.startsWith('audio/')) {
        return 'Voice';
    }
    return 'Document';
}
