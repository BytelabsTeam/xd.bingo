export type ThemeColor = 'default' | 'ocean' | 'forest' | 'sunset' | 'rose';
export type ThemeMode = 'light' | 'dark';

export interface ThemeState {
    color: ThemeColor;
    mode: ThemeMode;
}

export const THEME_COLORS: { id: ThemeColor; swatch: string }[] = [
    { id: 'default', swatch: 'oklch(55% 0.2 264)' },
    { id: 'ocean', swatch: 'oklch(55% 0.18 230)' },
    { id: 'forest', swatch: 'oklch(52% 0.16 150)' },
    { id: 'sunset', swatch: 'oklch(58% 0.18 45)' },
    { id: 'rose', swatch: 'oklch(55% 0.2 350)' },
];

const COLOR_KEY = 'nahsenas_theme_color';
const MODE_KEY = 'nahsenas_theme_mode';
const INTRO_KEY = 'nahsenas_theme_intro_seen';

const VALID_COLORS = new Set<ThemeColor>(THEME_COLORS.map((t) => t.id));

export function getStoredTheme(): ThemeState {
    const storedColor = localStorage.getItem(COLOR_KEY);
    const storedMode = localStorage.getItem(MODE_KEY);

    return {
        color: storedColor && VALID_COLORS.has(storedColor as ThemeColor)
            ? (storedColor as ThemeColor)
            : 'default',
        mode: storedMode === 'dark' ? 'dark' : 'light',
    };
}

export function setStoredTheme(color: ThemeColor, mode: ThemeMode): void {
    localStorage.setItem(COLOR_KEY, color);
    localStorage.setItem(MODE_KEY, mode);
}

export function hasSeenThemeIntro(): boolean {
    return localStorage.getItem(INTRO_KEY) === '1';
}

export function markThemeIntroSeen(): void {
    localStorage.setItem(INTRO_KEY, '1');
}

const THEME_META_COLORS: Record<ThemeColor, Record<ThemeMode, string>> = {
    default: { light: '#fafafa', dark: '#1a1a22' },
    ocean: { light: '#f5f8fc', dark: '#141820' },
    forest: { light: '#f5faf7', dark: '#141a16' },
    sunset: { light: '#faf8f5', dark: '#1a1814' },
    rose: { light: '#faf5f7', dark: '#1a1418' },
};

function syncThemeColorMeta(color: ThemeColor, mode: ThemeMode): void {
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', THEME_META_COLORS[color][mode]);
    }
}

export function applyDocumentTheme(color: ThemeColor, mode: ThemeMode): void {
    document.documentElement.dataset.themeColor = color;
    document.documentElement.dataset.themeMode = mode;
    syncThemeColorMeta(color, mode);
}

const initialTheme = getStoredTheme();
applyDocumentTheme(initialTheme.color, initialTheme.mode);
