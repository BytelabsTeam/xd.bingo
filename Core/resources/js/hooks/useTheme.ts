import { useCallback, useState } from 'react';
import {
    applyDocumentTheme,
    getStoredTheme,
    setStoredTheme,
    type ThemeColor,
    type ThemeMode,
} from '@/lib/theme';

export function useTheme() {
    const [theme, setTheme] = useState(getStoredTheme);

    const setColor = useCallback((color: ThemeColor) => {
        setTheme((prev) => {
            const next = { ...prev, color };
            setStoredTheme(next.color, next.mode);
            applyDocumentTheme(next.color, next.mode);
            return next;
        });
    }, []);

    const setMode = useCallback((mode: ThemeMode) => {
        setTheme((prev) => {
            const next = { ...prev, mode };
            setStoredTheme(next.color, next.mode);
            applyDocumentTheme(next.color, next.mode);
            return next;
        });
    }, []);

    return {
        color: theme.color,
        mode: theme.mode,
        setColor,
        setMode,
    };
}
