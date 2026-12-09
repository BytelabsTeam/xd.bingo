import { useEffect, useState } from 'react';
import { getGameTheme, setGameTheme, type GameThemeState } from '@/lib/chat-message-store';
import type { TruthOrDareCategoryCode } from '@/types/api';

export function useChatGameTheme(sessionId: number | null, categoryCode: string | null | undefined) {
    const [theme, setTheme] = useState<GameThemeState | null>(null);

    useEffect(() => {
        if (sessionId == null) {
            setTheme(null);
            return;
        }

        let cancelled = false;

        void getGameTheme(sessionId).then((stored) => {
            if (!cancelled) {
                setTheme(stored ?? null);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [sessionId]);

    useEffect(() => {
        if (sessionId == null || !categoryCode) {
            return;
        }

        const code = categoryCode as TruthOrDareCategoryCode;
        const next: GameThemeState = {
            sessionId,
            categoryCode: code,
            updatedAt: new Date().toISOString(),
        };

        setTheme(next);
        void setGameTheme(next);
    }, [sessionId, categoryCode]);

    return theme;
}
