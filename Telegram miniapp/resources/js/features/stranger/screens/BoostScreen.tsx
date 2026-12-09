import { useEffect, useState } from 'react';
import { IconBolt, IconChevronLeft } from '@/components/ui/AppIcon';
import {
    activateDiscoveryBoost,
    formatBoostRemaining,
    isBoostActive,
} from '@/features/stranger/controllers/boostController';
import { goBack } from '@/features/stranger/controllers/navigationController';
import { useStrangerStore } from '../state/strangerStore';

const IMPACTS = [
    {
        n: '۰۱',
        title: 'اول صف کشف',
        line: 'پروفایلت می‌پره بالای لیست جنس مخالف — قبل از بقیه دیده می‌شی.',
    },
    {
        n: '۰۲',
        title: 'موج لایک و درخواست',
        line: 'هرچی بیشتر دیده شی، لایک و درخواست چت بیشتری میاد سمتت.',
    },
    {
        n: '۰۳',
        title: 'مسیر کوتاه‌تر تا چت',
        line: 'از دیده شدن تا شروع حرف، فاصله کمتر می‌شه و شانس دوست جدید بالاتر.',
    },
] as const;

export function BoostScreen() {
    const boostExpiresAt = useStrangerStore((s) => s.cachedProfile?.boost_expires_at);
    const setCachedProfile = useStrangerStore((s) => s.setCachedProfile);
    const showToast = useStrangerStore((s) => s.showToast);
    const [busy, setBusy] = useState(false);
    const [active, setActive] = useState(() => isBoostActive(boostExpiresAt));
    const [remainingMs, setRemainingMs] = useState(() =>
        boostExpiresAt && isBoostActive(boostExpiresAt)
            ? Date.parse(boostExpiresAt) - Date.now()
            : 0,
    );

    useEffect(() => {
        const nowActive = isBoostActive(boostExpiresAt);
        setActive(nowActive);
        if (!boostExpiresAt || !nowActive) {
            setRemainingMs(0);
            return undefined;
        }

        const tick = () => {
            const left = Date.parse(boostExpiresAt) - Date.now();
            setRemainingMs(left);
            if (left <= 0) {
                setActive(false);
                const profile = useStrangerStore.getState().cachedProfile;
                if (profile?.boost_expires_at) {
                    setCachedProfile({ ...profile, boost_expires_at: null });
                }
            }
        };
        tick();
        const id = window.setInterval(tick, 1000);
        return () => window.clearInterval(id);
    }, [boostExpiresAt, setCachedProfile]);

    const onActivate = () => {
        if (busy || active) {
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
        <section id="screen-boost" className="screen screen-boost screen-boost--brutal active">
            <div className="boost-land">
                <header className="boost-land__header">
                    <button
                        type="button"
                        className="boost-land__icon-btn"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="boost-land__title">بوست کشف</h1>
                    <span className="boost-land__header-spacer" aria-hidden="true" />
                </header>

                <div className="boost-land__scroll">
                    <div className={`boost-land__stage${active ? ' is-live' : ''}`} aria-hidden="true">
                        <span className="boost-land__aura boost-land__aura--a" />
                        <span className="boost-land__aura boost-land__aura--b" />
                        <span className="boost-land__flash" />
                        <span className="boost-land__shock boost-land__shock--a" />
                        <span className="boost-land__shock boost-land__shock--b" />
                        <span className="boost-land__shock boost-land__shock--c" />
                        <span className="boost-land__orbit boost-land__orbit--1">
                            <IconBolt width={16} height={16} filled />
                        </span>
                        <span className="boost-land__orbit boost-land__orbit--2">
                            <IconBolt width={12} height={12} filled />
                        </span>
                        <span className="boost-land__orbit boost-land__orbit--3">
                            <IconBolt width={14} height={14} filled />
                        </span>
                        <span className={`boost-land__core${active ? ' is-active' : ''}`}>
                            <IconBolt width={78} height={78} filled />
                        </span>
                    </div>

                    <div className="boost-land__copy">
                        <p className="boost-land__kicker">Discovery Boost</p>
                        <h2 className="boost-land__headline">
                            {active ? (
                                <>
                                    بوستت
                                    <span className="boost-land__headline-accent"> روشنه</span>
                                </>
                            ) : (
                                <>
                                    بپر
                                    <span className="boost-land__headline-accent"> اول صف</span>
                                </>
                            )}
                        </h2>
                        <p className="boost-land__lead">
                            {active
                                ? 'تا پایان تایمر، پروفایلت اولویت بالاتری تو کشف داره.'
                                : 'یک بوست، پروفایلت رو جلوی چشم‌هایی می‌ذاره که هنوز ندیدنت.'}
                        </p>
                    </div>

                    <ol className="boost-land__impacts" aria-label="چی بهت می‌ده">
                        {IMPACTS.map((item, index) => (
                            <li
                                key={item.n}
                                className={`boost-land__impact boost-land__impact--${index + 1}`}
                                style={{ animationDelay: `${0.18 + index * 0.1}s` }}
                            >
                                <span className="boost-land__impact-n" aria-hidden="true">
                                    {item.n}
                                </span>
                                <div className="boost-land__impact-body">
                                    <span className="boost-land__impact-title">{item.title}</span>
                                    <span className="boost-land__impact-line">{item.line}</span>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>

                <footer className="boost-land__footer">
                    {active && remainingMs > 0 ? (
                        <div className="boost-land__active" role="status">
                            <div className="boost-land__active-row">
                                <span className="boost-land__active-label">
                                    <IconBolt width={18} height={18} filled aria-hidden="true" />
                                    بوست فعال
                                </span>
                                <span className="boost-land__active-time" dir="ltr">
                                    {formatBoostRemaining(remainingMs)}
                                </span>
                            </div>
                            <p className="boost-land__active-sub">زمان باقی‌مانده</p>
                        </div>
                    ) : (
                        <button
                            type="button"
                            className="boost-land__cta"
                            onClick={onActivate}
                            disabled={busy}
                            id="btn-boost-landing-activate"
                            aria-label="فعال‌سازی بوست کشف"
                        >
                            <IconBolt width={20} height={20} filled aria-hidden="true" />
                            <span className="boost-land__cta-label">
                                {busy ? 'در حال فعال‌سازی…' : 'فعال‌سازی بوست'}
                            </span>
                        </button>
                    )}
                </footer>
            </div>
        </section>
    );
}
