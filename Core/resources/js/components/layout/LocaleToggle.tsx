import { useTranslation } from 'react-i18next';
import { useLocale } from '@/hooks/useLocale';
import { cn } from '@/lib/utils';

interface LocaleToggleProps {
    className?: string;
}

export function LocaleToggle({ className }: LocaleToggleProps) {
    const { t } = useTranslation();
    const { locale, setLocale } = useLocale();

    return (
        <div
            className={cn(
                'inline-flex rounded-full border border-border bg-muted p-0.5',
                className,
            )}
            role="group"
            aria-label={t('common.language')}
        >
            <button
                type="button"
                onClick={() => setLocale('fa')}
                className={cn(
                    'min-w-[2.25rem] rounded-full px-2.5 py-1 text-xs font-semibold transition-colors',
                    locale === 'fa'
                        ? 'bg-card text-brand shadow-sm'
                        : 'text-muted-foreground hover:text-foreground',
                )}
                aria-pressed={locale === 'fa'}
            >
                فا
            </button>
            <button
                type="button"
                onClick={() => setLocale('en')}
                className={cn(
                    'min-w-[2.25rem] rounded-full px-2.5 py-1 text-xs font-semibold transition-colors',
                    locale === 'en'
                        ? 'bg-card text-brand shadow-sm'
                        : 'text-muted-foreground hover:text-foreground',
                )}
                aria-pressed={locale === 'en'}
            >
                EN
            </button>
        </div>
    );
}
