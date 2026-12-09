import type { TruthOrDareCategoryCode } from '@/types/api';

export interface GameThemePalette {
    accent: string;
    glow: string;
    gradientFrom: string;
    gradientTo: string;
}

const PALETTES: Record<TruthOrDareCategoryCode, GameThemePalette> = {
    truth: {
        accent: 'rgb(59 130 246)',
        glow: 'rgba(59, 130, 246, 0.25)',
        gradientFrom: 'rgba(59, 130, 246, 0.18)',
        gradientTo: 'rgba(147, 197, 253, 0.08)',
    },
    truth_adult: {
        accent: 'rgb(168 85 247)',
        glow: 'rgba(168, 85, 247, 0.25)',
        gradientFrom: 'rgba(168, 85, 247, 0.2)',
        gradientTo: 'rgba(233, 213, 255, 0.08)',
    },
    dare: {
        accent: 'rgb(249 115 22)',
        glow: 'rgba(249, 115, 22, 0.25)',
        gradientFrom: 'rgba(249, 115, 22, 0.2)',
        gradientTo: 'rgba(254, 215, 170, 0.08)',
    },
    dare_adult: {
        accent: 'rgb(244 63 94)',
        glow: 'rgba(244, 63, 94, 0.25)',
        gradientFrom: 'rgba(244, 63, 94, 0.2)',
        gradientTo: 'rgba(254, 205, 211, 0.08)',
    },
};

const DEFAULT_PALETTE: GameThemePalette = {
    accent: 'rgb(var(--brand-rgb, 99 102 241))',
    glow: 'rgba(99, 102, 241, 0.2)',
    gradientFrom: 'rgba(99, 102, 241, 0.15)',
    gradientTo: 'rgba(199, 210, 254, 0.06)',
};

export function getCategoryPalette(code: string | null | undefined): GameThemePalette {
    if (!code) {
        return DEFAULT_PALETTE;
    }
    return PALETTES[code as TruthOrDareCategoryCode] ?? DEFAULT_PALETTE;
}
