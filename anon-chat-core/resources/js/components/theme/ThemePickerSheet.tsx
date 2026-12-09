import { Check, Moon, Sun } from 'lucide-react';
import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useTheme } from '@/hooks/useTheme';
import { markThemeIntroSeen, THEME_COLORS, type ThemeColor } from '@/lib/theme';
import { cn } from '@/lib/utils';

interface ThemePickerSheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

const COLOR_LABEL_KEYS: Record<ThemeColor, string> = {
    default: 'theme.colorDefault',
    ocean: 'theme.colorOcean',
    forest: 'theme.colorForest',
    sunset: 'theme.colorSunset',
    rose: 'theme.colorRose',
};

export function ThemePickerSheet({ open, onOpenChange }: ThemePickerSheetProps) {
    const { t } = useTranslation();
    const { color, mode, setColor, setMode } = useTheme();

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    const handleClose = () => {
        markThemeIntroSeen();
        onOpenChange(false);
    };

    if (!open) return null;

    return createPortal(
        <div className="fixed inset-0 z-[200]">
            <button
                type="button"
                className="absolute inset-0 bg-black/45 transition-opacity"
                aria-label={t('theme.done')}
                onClick={handleClose}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-sm">
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="theme-picker-title"
                    className={cn(
                        'relative bg-card shadow-2xl',
                        'rounded-t-[20px] p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:pb-6',
                    )}
                >
                    <h2 id="theme-picker-title" className="pe-2 text-lg font-semibold text-foreground">
                        {t('theme.title')}
                    </h2>

                    <div
                        className="mt-5 inline-flex w-full rounded-full border border-border bg-muted p-0.5"
                        role="group"
                        aria-label={t('theme.title')}
                    >
                        <button
                            type="button"
                            onClick={() => setMode('light')}
                            className={cn(
                                'flex flex-1 items-center justify-center gap-1.5 rounded-full py-2 text-sm font-medium transition-colors',
                                mode === 'light'
                                    ? 'bg-card text-brand shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            aria-pressed={mode === 'light'}
                        >
                            <Sun className="h-4 w-4" />
                            {t('theme.modeLight')}
                        </button>
                        <button
                            type="button"
                            onClick={() => setMode('dark')}
                            className={cn(
                                'flex flex-1 items-center justify-center gap-1.5 rounded-full py-2 text-sm font-medium transition-colors',
                                mode === 'dark'
                                    ? 'bg-card text-brand shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                            aria-pressed={mode === 'dark'}
                        >
                            <Moon className="h-4 w-4" />
                            {t('theme.modeDark')}
                        </button>
                    </div>

                    <div className="mt-5 grid grid-cols-5 gap-3">
                        {THEME_COLORS.map(({ id, swatch }) => {
                            const isActive = color === id;

                            return (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => setColor(id)}
                                    className="flex flex-col items-center gap-1.5"
                                    aria-pressed={isActive}
                                    aria-label={t(COLOR_LABEL_KEYS[id])}
                                >
                                    <span
                                        className={cn(
                                            'relative flex h-11 w-11 items-center justify-center rounded-full transition-transform',
                                            isActive && 'ring-2 ring-brand ring-offset-2 ring-offset-card',
                                        )}
                                        style={{ backgroundColor: swatch }}
                                    >
                                        {isActive && (
                                            <Check className="h-5 w-5 text-white drop-shadow-sm" strokeWidth={2.5} />
                                        )}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-[10px] font-medium leading-tight',
                                            isActive ? 'text-brand' : 'text-muted-foreground',
                                        )}
                                    >
                                        {t(COLOR_LABEL_KEYS[id])}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <Button className="mt-6 w-full" onClick={handleClose}>
                        {t('theme.done')}
                    </Button>
                </div>
            </div>
        </div>,
        document.body,
    );
}
