import { useStrangerStore } from '../state/strangerStore';

interface ServerDownScreenProps {
    onRetry: () => void;
}

/**
 * Full-screen gate shown when Nahsenas Core (or our backend) is unreachable on
 * startup. It replaces the mini-app entirely so the user never sees a shell full
 * of empty/failed states. The copy owns the fault ("this is on us") and reassures
 * that it's temporary.
 */
export function ServerDownScreen({ onRetry }: ServerDownScreenProps) {
    const retrying = useStrangerStore((s) => s.coreRetrying);

    return (
        <section id="screen-server-down" className="screen active server-down" dir="rtl">
            <div className="server-down__inner">
                <div className="server-down__icon" aria-hidden="true">
                    <svg viewBox="0 0 96 96" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="18" y="16" width="60" height="26" rx="7" className="server-down__rack" />
                        <rect x="18" y="54" width="60" height="26" rx="7" className="server-down__rack" />
                        <circle cx="30" cy="29" r="3.2" className="server-down__led" />
                        <line x1="42" y1="29" x2="66" y2="29" className="server-down__slot" />
                        <circle cx="30" cy="67" r="3.2" className="server-down__led" />
                        <line x1="42" y1="67" x2="66" y2="67" className="server-down__slot" />
                        {/* Disconnect bolt */}
                        <path
                            d="M54 30 L46 48 L53 48 L48 66 L64 44 L56 44 L62 30 Z"
                            className="server-down__bolt"
                        />
                    </svg>
                </div>

                <h2 className="server-down__title">ارتباط با سرور برقرار نشد</h2>
                <p className="server-down__desc">
                    سرورهای ما همین حالا در حال به‌روزرسانی یا رفع یک اختلال موقتی هستند.
                    این مشکل از سمت ماست، نه شما — و تا دقایقی دیگر برطرف می‌شود.
                    لطفاً کمی صبر کنید و دوباره تلاش کنید.
                </p>

                <button
                    type="button"
                    className="server-down__retry"
                    onClick={onRetry}
                    disabled={retrying}
                >
                    {retrying ? 'در حال تلاش…' : 'تلاش دوباره'}
                </button>
            </div>
        </section>
    );
}
