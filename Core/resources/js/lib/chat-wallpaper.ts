export type ChatWallpaperPattern = 'dots' | 'grid' | 'lines' | 'waves' | 'bubbles' | 'plain';

export type ChatWallpaperColor = 'mist' | 'cream' | 'sage' | 'lavender' | 'sand' | 'sky' | 'slate';

export interface ChatWallpaperSettings {
    pattern: ChatWallpaperPattern;
    color: ChatWallpaperColor;
    customImageDataUrl: string | null;
}

export const CHAT_WALLPAPER_PATTERNS: { id: ChatWallpaperPattern; labelKey: string }[] = [
    { id: 'dots', labelKey: 'chat.wallpaper.patternDots' },
    { id: 'grid', labelKey: 'chat.wallpaper.patternGrid' },
    { id: 'lines', labelKey: 'chat.wallpaper.patternLines' },
    { id: 'waves', labelKey: 'chat.wallpaper.patternWaves' },
    { id: 'bubbles', labelKey: 'chat.wallpaper.patternBubbles' },
    { id: 'plain', labelKey: 'chat.wallpaper.patternPlain' },
];

export const CHAT_WALLPAPER_COLORS: { id: ChatWallpaperColor; swatch: string }[] = [
    { id: 'mist', swatch: '#dfe6ed' },
    { id: 'cream', swatch: '#f5f0e6' },
    { id: 'sage', swatch: '#e8f0e8' },
    { id: 'lavender', swatch: '#ece8f5' },
    { id: 'sand', swatch: '#f2ebe3' },
    { id: 'sky', swatch: '#e6f0f8' },
    { id: 'slate', swatch: '#2a3140' },
];

const STORAGE_KEY = 'nahsenas_chat_wallpaper';
const TOUR_KEY = 'nahsenas_chat_tour_seen';
export const WALLPAPER_UPDATED_EVENT = 'nahsenas-chat-wallpaper-updated';

const DEFAULT_SETTINGS: ChatWallpaperSettings = {
    pattern: 'dots',
    color: 'mist',
    customImageDataUrl: null,
};

const VALID_PATTERNS = new Set(CHAT_WALLPAPER_PATTERNS.map((p) => p.id));
const VALID_COLORS = new Set(CHAT_WALLPAPER_COLORS.map((c) => c.id));

export function getDefaultChatWallpaper(): ChatWallpaperSettings {
    return { ...DEFAULT_SETTINGS };
}

export function getStoredChatWallpaper(): ChatWallpaperSettings {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (!raw) return getDefaultChatWallpaper();
        const parsed = JSON.parse(raw) as Partial<ChatWallpaperSettings>;
        return {
            pattern:
                parsed.pattern && VALID_PATTERNS.has(parsed.pattern)
                    ? parsed.pattern
                    : DEFAULT_SETTINGS.pattern,
            color:
                parsed.color && VALID_COLORS.has(parsed.color)
                    ? parsed.color
                    : DEFAULT_SETTINGS.color,
            customImageDataUrl:
                typeof parsed.customImageDataUrl === 'string' ? parsed.customImageDataUrl : null,
        };
    } catch {
        return getDefaultChatWallpaper();
    }
}

export function setStoredChatWallpaper(settings: ChatWallpaperSettings): void {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));
    window.dispatchEvent(new Event(WALLPAPER_UPDATED_EVENT));
}

export function hasSeenChatTour(): boolean {
    return localStorage.getItem(TOUR_KEY) === '1';
}

export function markChatTourSeen(): void {
    localStorage.setItem(TOUR_KEY, '1');
}

const MAX_IMAGE_BYTES = 1_500_000;
const MAX_IMAGE_DIMENSION = 1280;

export async function processWallpaperImageFile(file: File): Promise<string> {
    if (!file.type.startsWith('image/')) {
        throw new Error('invalid_type');
    }

    const dataUrl = await readFileAsDataUrl(file);
    const resized = await resizeImageDataUrl(dataUrl, MAX_IMAGE_DIMENSION);

    const approxBytes = Math.ceil((resized.length * 3) / 4);
    if (approxBytes > MAX_IMAGE_BYTES) {
        throw new Error('too_large');
    }

    return resized;
}

function readFileAsDataUrl(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(new Error('read_failed'));
        reader.readAsDataURL(file);
    });
}

function resizeImageDataUrl(dataUrl: string, maxDim: number): Promise<string> {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => {
            let { width, height } = img;
            if (width > maxDim || height > maxDim) {
                const scale = maxDim / Math.max(width, height);
                width = Math.round(width * scale);
                height = Math.round(height * scale);
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                reject(new Error('canvas_failed'));
                return;
            }
            ctx.drawImage(img, 0, 0, width, height);
            resolve(canvas.toDataURL('image/jpeg', 0.82));
        };
        img.onerror = () => reject(new Error('decode_failed'));
        img.src = dataUrl;
    });
}
