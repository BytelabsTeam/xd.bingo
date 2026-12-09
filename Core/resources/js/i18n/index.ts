import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import fa from '@/i18n/locales/fa.json';
import en from '@/i18n/locales/en.json';

export type Locale = 'fa' | 'en';

const LOCALE_KEY = 'nahsenas_locale';

export function getStoredLocale(): Locale {
    const stored = localStorage.getItem(LOCALE_KEY);
    return stored === 'en' ? 'en' : 'fa';
}

export function setStoredLocale(locale: Locale): void {
    localStorage.setItem(LOCALE_KEY, locale);
}

export function applyDocumentLocale(locale: Locale): void {
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'fa' ? 'rtl' : 'ltr';
    document.body.classList.remove('font-locale-fa', 'font-locale-en');
    document.body.classList.add(locale === 'fa' ? 'font-locale-fa' : 'font-locale-en');
}

const initialLocale = getStoredLocale();
applyDocumentLocale(initialLocale);

void i18n.use(initReactI18next).init({
    resources: {
        fa: { translation: fa },
        en: { translation: en },
    },
    lng: initialLocale,
    fallbackLng: 'fa',
    interpolation: { escapeValue: false },
});

export default i18n;
