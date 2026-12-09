import { create } from 'zustand';

/**
 * Per-message on-demand download state for incoming chat media. Incoming photos,
 * videos, voice notes and documents are NOT fetched until the user taps the
 * download control (Telegram-style), so this store tracks the download lifecycle
 * and the resolved object URL keyed by server message id.
 */
export type MediaDownloadStatus = 'idle' | 'loading' | 'done' | 'error';

export interface MediaDownloadEntry {
    status: MediaDownloadStatus;
    /** 0..1 real byte-progress; 0 while a length-less stream is indeterminate. */
    progress: number;
    /** Object/blob URL (or fallback direct URL) once the download completes. */
    url?: string;
    /**
     * True only after the user explicitly tapped download (not cache hydrate).
     * Voice bubbles consume this once to auto-play, then clear it.
     */
    playOnReady?: boolean;
}

interface MediaDownloadState {
    entries: Record<number, MediaDownloadEntry>;
    setEntry: (id: number, patch: Partial<MediaDownloadEntry>) => void;
    reset: (id: number) => void;
}

const DEFAULT_ENTRY: MediaDownloadEntry = { status: 'idle', progress: 0 };

export const useMediaDownloadStore = create<MediaDownloadState>((set) => ({
    entries: {},
    setEntry: (id, patch) =>
        set((state) => ({
            entries: {
                ...state.entries,
                [id]: { ...(state.entries[id] ?? DEFAULT_ENTRY), ...patch },
            },
        })),
    reset: (id) =>
        set((state) => {
            if (!(id in state.entries)) {
                return state;
            }
            const next = { ...state.entries };
            delete next[id];
            return { entries: next };
        }),
}));
