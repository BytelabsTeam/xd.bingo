import { type ClassValue, clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function formatCoins(amount: number, locale: string): string {
    return new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(amount);
}

export function formatDateTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'fa' ? 'fa-IR' : 'en-US', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(iso));
}

export function formatTime(iso: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'fa' ? 'fa-IR' : 'en-US', {
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}

export function isSameCalendarDay(a: string, b: string): boolean {
    const dateA = new Date(a);
    const dateB = new Date(b);
    return (
        dateA.getFullYear() === dateB.getFullYear() &&
        dateA.getMonth() === dateB.getMonth() &&
        dateA.getDate() === dateB.getDate()
    );
}

export type ChatDayLabels = {
    today: string;
    yesterday: string;
};

export function formatChatDayLabel(iso: string, locale: string, labels: ChatDayLabels): string {
    const date = new Date(iso);
    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const startOfMessageDay = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    const dayDiff = Math.round(
        (startOfToday.getTime() - startOfMessageDay.getTime()) / (24 * 60 * 60 * 1000),
    );

    if (dayDiff === 0) return labels.today;
    if (dayDiff === 1) return labels.yesterday;

    return new Intl.DateTimeFormat(locale === 'fa' ? 'fa-IR' : 'en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(date);
}

export function getPollingInterval(activeMs: number, hiddenMs: number): number {
    return document.hidden ? hiddenMs : activeMs;
}

export function generateDeviceId(): string {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return `web-${Date.now()}-${Math.random().toString(36).slice(2, 11)}`;
}
