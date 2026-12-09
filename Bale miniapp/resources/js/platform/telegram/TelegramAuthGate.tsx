import { useEffect, useState, type ReactNode } from 'react';
import { TelegramGateScreen } from '@/components/layout/TelegramGateScreen';
import { hideXdSplash } from '@/platform/splash';
import { isTelegramMockMode } from './mockTelegramWebApp';
import { isAppDebug } from '@/platform/miniappConfig';
import { waitForTelegramInitData } from './initData';

type GateState = 'checking' | 'allowed' | 'blocked';

/**
 * Central entry-point guard for **every** mini-app route. When the app is opened
 * outside Telegram there is no `initData`, so no request can ever authenticate
 * against Core — every page would render as an empty shell full of failed
 * requests. Instead of letting any page mount in that state, we check for
 * Telegram identity once, up front, and swap the whole app for a single honest
 * {@see TelegramGateScreen} ("open me inside Telegram") when it's missing.
 *
 * Mock/local and debug builds are never gated so development keeps working
 * without a real Telegram client (mirrors `shouldBlockOnAuthFailure`).
 */
export function TelegramAuthGate({ children }: { children: ReactNode }) {
    const [state, setState] = useState<GateState>(() =>
        isTelegramMockMode() || isAppDebug() ? 'allowed' : 'checking',
    );
    const [retrying, setRetrying] = useState(false);

    useEffect(() => {
        if (state !== 'checking') {
            return;
        }

        let cancelled = false;

        void (async () => {
            const initData = await waitForTelegramInitData();
            if (cancelled) {
                return;
            }

            if (initData) {
                setState('allowed');
            } else {
                setState('blocked');
                hideXdSplash();
            }
            setRetrying(false);
        })();

        return () => {
            cancelled = true;
        };
    }, [state]);

    if (state === 'allowed') {
        return <>{children}</>;
    }

    if (state === 'blocked') {
        return (
            <TelegramGateScreen
                retrying={retrying}
                onRetry={() => {
                    setRetrying(true);
                    setState('checking');
                }}
            />
        );
    }

    // 'checking' — the static splash is still up; render nothing so it stays visible.
    return null;
}
