import { useCallback } from 'react';
import { useTranslation } from 'react-i18next';
import {
    applyDocumentLocale,
    setStoredLocale,
    type Locale,
} from '@/i18n';

export function useLocale() {
    const { i18n } = useTranslation();

    const locale = (i18n.language === 'en' ? 'en' : 'fa') as Locale;

    const setLocale = useCallback(
        (next: Locale) => {
            setStoredLocale(next);
            applyDocumentLocale(next);
            void i18n.changeLanguage(next);
        },
        [i18n],
    );

    const toggleLocale = useCallback(() => {
        setLocale(locale === 'fa' ? 'en' : 'fa');
    }, [locale, setLocale]);

    return { locale, setLocale, toggleLocale };
}
