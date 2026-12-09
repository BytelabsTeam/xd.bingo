import { useEffect } from 'react';
import { useStrangerStore } from '../state/strangerStore';

/** Short full-app pulse after Discovery Boost activation. */
export function BoostEffectOverlay() {
    const until = useStrangerStore((s) => s.boostEffectUntil);
    const clear = useStrangerStore((s) => s.clearBoostEffect);
    const active = until != null && until > Date.now();

    useEffect(() => {
        if (!active || until == null) {
            return;
        }
        const delay = Math.max(0, until - Date.now());
        const id = window.setTimeout(() => clear(), delay);
        return () => window.clearTimeout(id);
    }, [active, until, clear]);

    if (!active) {
        return null;
    }

    return <div className="boost-effect-overlay" aria-hidden="true" />;
}
