import { useEffect, useState } from 'react';
import { IconBolt } from '@/components/ui/AppIcon';
import { formatBoostRemaining } from '@/features/stranger/controllers/boostController';

export function BoostTimerBanner({ expiresAt }: { expiresAt: string }) {
    const [remainingMs, setRemainingMs] = useState(() => Date.parse(expiresAt) - Date.now());

    useEffect(() => {
        const tick = () => setRemainingMs(Date.parse(expiresAt) - Date.now());
        tick();
        const id = window.setInterval(tick, 1000);
        return () => window.clearInterval(id);
    }, [expiresAt]);

    if (remainingMs <= 0) {
        return null;
    }

    return (
        <div className="boost-timer-banner" role="status">
            <span className="boost-timer-banner__icon" aria-hidden="true">
                <IconBolt width={22} height={22} filled />
            </span>
            <span className="boost-timer-banner__text">
                <span className="boost-timer-banner__title">بوست فعال</span>
                <span className="boost-timer-banner__sub">تا پایان بوست، پروفایل شما اول لیست جنس مخالف قرار دارد</span>
            </span>
            <span className="boost-timer-banner__time" dir="ltr">
                {formatBoostRemaining(remainingMs)}
            </span>
        </div>
    );
}
