import { useEffect, useState } from 'react';
import { IconSparkles } from '@/components/ui/AppIcon';
import {
    activateDiscoveryBoost,
    isBoostActive,
} from '@/features/stranger/controllers/boostController';
import { useStrangerStore } from '../state/strangerStore';
import { BoostTimerBanner } from './BoostTimerBanner';

export function BoostPromoCard() {
    const boostExpiresAt = useStrangerStore((s) => s.cachedProfile?.boost_expires_at);
    const setCachedProfile = useStrangerStore((s) => s.setCachedProfile);
    const showToast = useStrangerStore((s) => s.showToast);
    const [busy, setBusy] = useState(false);
    const [active, setActive] = useState(() => isBoostActive(boostExpiresAt));

    useEffect(() => {
        setActive(isBoostActive(boostExpiresAt));
        if (!boostExpiresAt || !isBoostActive(boostExpiresAt)) {
            return;
        }
        const ms = Date.parse(boostExpiresAt) - Date.now();
        const id = window.setTimeout(() => {
            setActive(false);
            const profile = useStrangerStore.getState().cachedProfile;
            if (profile) {
                setCachedProfile({ ...profile, boost_expires_at: null });
            }
        }, Math.max(0, ms + 50));
        return () => window.clearTimeout(id);
    }, [boostExpiresAt, setCachedProfile]);

    if (active && boostExpiresAt) {
        return <BoostTimerBanner expiresAt={boostExpiresAt} />;
    }

    const onActivate = () => {
        if (busy) {
            return;
        }
        setBusy(true);
        void activateDiscoveryBoost()
            .catch((err) => {
                if (err && typeof err === 'object' && 'status' in err && (err as { status?: number }).status === 402) {
                    return;
                }
                showToast(err instanceof Error ? err.message : 'خطا در فعال‌سازی بوست', 'error');
            })
            .finally(() => setBusy(false));
    };

    return (
        <div className="boost-promo">
            <div className="boost-promo__body">
                <span className="boost-promo__icon" aria-hidden="true">
                    <IconSparkles width={26} height={26} />
                </span>
                <span className="boost-promo__text">
                    <span className="boost-promo__title">بوست کشف</span>
                    <span className="boost-promo__sub">
                        با خرید بوست ادم های بیشتری شما رو میبینن
                    </span>
                </span>
            </div>
            <button
                type="button"
                className="boost-promo__cta"
                onClick={onActivate}
                disabled={busy}
                id="btn-boost-promo-hub"
                aria-label="فعال‌سازی بوست کشف"
            >
                <span>{busy ? '…' : 'بوست'}</span>
            </button>
        </div>
    );
}
