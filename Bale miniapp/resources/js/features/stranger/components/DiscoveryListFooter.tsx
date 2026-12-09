import { useEffect, useState } from 'react';
import { openPlans } from '@/features/stranger/controllers/plansController';
import {
    formatDiscoveryRefreshClock,
    formatDiscoveryRefreshCountdown,
} from '../helpers/discoveryFilters';
import { useStrangerStore } from '../state/strangerStore';

export type DiscoveryListFooterVariant = 'grid' | 'reels';
export type DiscoveryListFooterMode = 'loading' | 'end' | 'cooldown';

interface DiscoveryListFooterProps {
    mode: DiscoveryListFooterMode;
    variant?: DiscoveryListFooterVariant;
    className?: string;
}

function useRefreshLabels(expiresAt: string | null): { countdown: string; clock: string } {
    const [countdown, setCountdown] = useState(() => formatDiscoveryRefreshCountdown(expiresAt));
    const [clock, setClock] = useState(() => formatDiscoveryRefreshClock(expiresAt));

    useEffect(() => {
        const tick = () => {
            setCountdown(formatDiscoveryRefreshCountdown(expiresAt));
            setClock(formatDiscoveryRefreshClock(expiresAt));
        };
        tick();
        if (!expiresAt) {
            return undefined;
        }
        const id = window.setInterval(tick, 1000);
        return () => window.clearInterval(id);
    }, [expiresAt]);

    return { countdown, clock };
}

/** Shared exhausted UI for both end-of-deck and empty cooldown (reels). */
function BrutalExhaustedState({
    clock,
    countdown,
    className = '',
}: {
    clock: string;
    countdown: string;
    className?: string;
}) {
    return (
        <div className={['dc-brutal-rest', className].filter(Boolean).join(' ')} role="status">
            <h2 className="dc-brutal-rest__title">فعلاً تموم شد</h2>

            <div className="dc-brutal-rest__time" aria-live="polite" aria-atomic="true">
                <span className="dc-brutal-rest__rule" aria-hidden="true" />
                <span className="dc-brutal-rest__clock">{clock}</span>
                <span className="dc-brutal-rest__rule" aria-hidden="true" />
            </div>

            <p className="dc-brutal-rest__hint">تا رفرش بعدی</p>
            <p className="dc-brutal-rest__sr-only">{countdown}</p>

            <button
                type="button"
                className="dc-brutal-rest__btn"
                onClick={() => openPlans()}
            >
                خرید پلن
            </button>
        </div>
    );
}

export function DiscoveryListFooter({
    mode,
    variant = 'grid',
    className = '',
}: DiscoveryListFooterProps) {
    const brutal = variant === 'reels';
    const expiresAt = useStrangerStore((s) => s.discoveryExpiresAt);
    const { countdown, clock } = useRefreshLabels(expiresAt);

    const rootClass = [
        brutal ? 'dc-brutal-end-inner' : 'discovery-list-footer',
        brutal ? '' : `discovery-list-footer--${variant}`,
        brutal
            ? (mode === 'loading' ? 'dc-brutal-end-inner--loading' : 'dc-brutal-end-inner--end')
            : (mode === 'loading' ? 'discovery-list-footer--loading' : 'discovery-list-footer--end'),
        className,
    ]
        .filter(Boolean)
        .join(' ');

    if (mode === 'loading') {
        return (
            <div className={rootClass} role="status" aria-live="polite">
                <span className={brutal ? 'dc-brutal-end__spinner' : 'spinner spinner--sm'} aria-hidden="true" />
                <span className={brutal ? 'dc-brutal-end__loading-text' : 'discovery-list-footer__loading-text'}>
                    در حال بارگذاری…
                </span>
            </div>
        );
    }

    if (brutal && (mode === 'cooldown' || mode === 'end')) {
        return <BrutalExhaustedState clock={clock} countdown={countdown} className={className} />;
    }

    const title = mode === 'cooldown' ? 'فعلاً تموم شد' : 'همه رو دیدی';
    const sub = mode === 'cooldown' ? countdown : 'تا رفرش بعدی صبر کن';

    return (
        <div className={rootClass}>
            <div className="discovery-end-cta">
                <div className="discovery-end-cta__body">
                    <span className="discovery-end-cta__text">
                        <span className="discovery-end-cta__title">{title}</span>
                        <span className="discovery-end-cta__sub">{sub}</span>
                        {mode === 'end' ? (
                            <span className="discovery-end-cta__countdown" aria-live="polite">
                                {countdown}
                            </span>
                        ) : null}
                    </span>
                </div>
                <button
                    type="button"
                    className="discovery-end-cta__btn"
                    onClick={() => openPlans()}
                >
                    خرید پلن
                </button>
            </div>
        </div>
    );
}
