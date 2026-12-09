/** Derive a soft multi-stop chat wallpaper palette from Telegram button/accent hue. */

export type ColorScheme = 'light' | 'dark';

interface Hsl {
    h: number;
    s: number;
    l: number;
}

/** Fallback when themeParams has no button/accent (local / empty WebApp). */
export const DEFAULT_WALLPAPER_BUTTON = '#2aab7a';

function clamp(n: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, n));
}

export function parseHexColor(input: string | null | undefined): Hsl | null {
    if (!input) {
        return null;
    }
    let hex = input.trim();
    if (hex.startsWith('#')) {
        hex = hex.slice(1);
    }
    if (hex.length === 3) {
        hex = hex
            .split('')
            .map((c) => c + c)
            .join('');
    }
    if (!/^[0-9a-fA-F]{6}$/.test(hex)) {
        return null;
    }
    const r = Number.parseInt(hex.slice(0, 2), 16) / 255;
    const g = Number.parseInt(hex.slice(2, 4), 16) / 255;
    const b = Number.parseInt(hex.slice(4, 6), 16) / 255;
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    const d = max - min;
    let h = 0;
    const l = (max + min) / 2;
    const s = d === 0 ? 0 : d / (1 - Math.abs(2 * l - 1));
    if (d !== 0) {
        switch (max) {
            case r:
                h = ((g - b) / d + (g < b ? 6 : 0)) / 6;
                break;
            case g:
                h = ((b - r) / d + 2) / 6;
                break;
            default:
                h = ((r - g) / d + 4) / 6;
                break;
        }
    }
    return { h: h * 360, s: s * 100, l: l * 100 };
}

function hsla(h: number, s: number, l: number, a = 1): string {
    const hh = ((h % 360) + 360) % 360;
    const ss = clamp(s, 0, 100);
    const ll = clamp(l, 0, 100);
    if (a >= 1) {
        return `hsl(${hh.toFixed(1)} ${ss.toFixed(1)}% ${ll.toFixed(1)}%)`;
    }
    return `hsla(${hh.toFixed(1)} ${ss.toFixed(1)}% ${ll.toFixed(1)}% / ${clamp(a, 0, 1)})`;
}

export interface ChatWallpaperCssVars {
    '--chat-wallpaper-base': string;
    '--chat-wallpaper-base-2': string;
    '--chat-wallpaper-a': string;
    '--chat-wallpaper-b': string;
    '--chat-wallpaper-c': string;
    '--chat-wallpaper-pattern': string;
    '--pattern-intensity': string;
}

/**
 * Build radial blob colors from the user's button hue.
 * Companions sit +40° (warm/orange) and +75° (gold/yellow) — e.g. green → orange/yellow.
 */
export function buildChatWallpaperVars(
    buttonOrAccent: string | null | undefined,
    scheme: ColorScheme,
): ChatWallpaperCssVars {
    const hsl = parseHexColor(buttonOrAccent) ?? parseHexColor(DEFAULT_WALLPAPER_BUTTON)!;
    const h = hsl.h;
    const hWarm = h + 42;
    const hGold = h + 78;
    // Keep saturation lively but not neon on wallpapers.
    const sat = clamp(hsl.s, 35, 72);

    if (scheme === 'light') {
        return {
            '--chat-wallpaper-base': hsla(h, sat * 0.45, 94),
            '--chat-wallpaper-base-2': hsla(hWarm, sat * 0.4, 91),
            '--chat-wallpaper-a': hsla(h, sat * 0.7, 72, 0.55),
            '--chat-wallpaper-b': hsla(hWarm, sat * 0.75, 68, 0.48),
            '--chat-wallpaper-c': hsla(hGold, sat * 0.65, 70, 0.42),
            '--chat-wallpaper-pattern': hsla(h, 25, 25, 0.28),
            '--pattern-intensity': '0.4',
        };
    }

    return {
        '--chat-wallpaper-base': hsla(h, sat * 0.55, 11),
        '--chat-wallpaper-base-2': hsla(hWarm, sat * 0.5, 14),
        '--chat-wallpaper-a': hsla(h, sat * 0.85, 34, 0.55),
        '--chat-wallpaper-b': hsla(hWarm, sat * 0.9, 38, 0.48),
        '--chat-wallpaper-c': hsla(hGold, sat * 0.8, 32, 0.4),
        '--chat-wallpaper-pattern': hsla(h, 15, 92, 0.2),
        '--pattern-intensity': '0.5',
    };
}

export function applyChatWallpaperCssVars(
    root: HTMLElement,
    buttonOrAccent: string | null | undefined,
    scheme: ColorScheme,
): void {
    const vars = buildChatWallpaperVars(buttonOrAccent, scheme);
    for (const [key, value] of Object.entries(vars)) {
        root.style.setProperty(key, value);
    }
}
