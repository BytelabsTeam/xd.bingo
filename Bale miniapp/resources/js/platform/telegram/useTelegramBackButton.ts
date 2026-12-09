import { useEffect, useRef } from 'react';
import { resolveTelegramWebApp } from './mockTelegramWebApp';

export function useTelegramBackButton(visible: boolean, onBack: () => void): void {
    const onBackRef = useRef(onBack);
    onBackRef.current = onBack;

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        const handler = () => onBackRef.current();

        wa.BackButton.onClick(handler);

        if (visible) {
            wa.BackButton.show();
        } else {
            wa.BackButton.hide();
        }

        return () => {
            wa.BackButton.offClick(handler);
            wa.BackButton.hide();
        };
    }, [visible]);
}
