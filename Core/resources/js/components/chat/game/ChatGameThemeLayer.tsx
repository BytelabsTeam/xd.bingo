import { getCategoryPalette } from '@/lib/chat-game-theme';
import { cn } from '@/lib/utils';

interface ChatGameThemeLayerProps {
    categoryCode?: string | null;
    active?: boolean;
    className?: string;
}

export function ChatGameThemeLayer({
    categoryCode,
    active = false,
    className,
}: ChatGameThemeLayerProps) {
    if (!active) {
        return null;
    }

    const palette = getCategoryPalette(categoryCode);

    return (
        <div
            aria-hidden
            className={cn(
                'pointer-events-none absolute inset-0 overflow-hidden animate-in fade-in duration-700',
                className,
            )}
        >
            <div
                className="absolute inset-0 opacity-90 transition-all duration-700"
                style={{
                    background: `linear-gradient(160deg, ${palette.gradientFrom} 0%, transparent 42%, ${palette.gradientTo} 100%)`,
                }}
            />
            <div
                className="absolute -top-20 left-1/4 h-56 w-56 rounded-full blur-3xl animate-pulse"
                style={{ backgroundColor: palette.glow, animationDuration: '4s' }}
            />
            <div
                className="absolute -bottom-10 right-1/4 h-40 w-40 rounded-full blur-3xl animate-pulse"
                style={{ backgroundColor: palette.glow, animationDuration: '5s', animationDelay: '1s' }}
            />
            <div
                className="absolute bottom-0 inset-x-0 h-1 transition-colors duration-500"
                style={{ backgroundColor: palette.accent, opacity: 0.7 }}
            />
        </div>
    );
}
