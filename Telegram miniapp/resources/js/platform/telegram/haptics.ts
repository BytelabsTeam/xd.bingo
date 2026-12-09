import { resolveTelegramWebApp } from './mockTelegramWebApp';

export function hapticImpact(style: 'light' | 'medium' | 'heavy' | 'rigid' | 'soft' = 'medium'): void {
    try {
        resolveTelegramWebApp().HapticFeedback?.impactOccurred(style);
    } catch {
        // Haptic is best-effort in Telegram Mini Apps.
    }
}

export function hapticSelectionChanged(): void {
    try {
        resolveTelegramWebApp().HapticFeedback?.selectionChanged();
    } catch {
        // Haptic is best-effort in Telegram Mini Apps.
    }
}
