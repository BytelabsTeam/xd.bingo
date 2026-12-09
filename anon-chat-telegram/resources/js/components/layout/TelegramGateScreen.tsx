interface TelegramGateScreenProps {
    /** Optional "try again" handler — re-checks whether Telegram auth is now available. */
    onRetry?: () => void;
    /** A re-check is in flight. */
    retrying?: boolean;
}

/**
 * Full-screen gate shown when the mini-app is opened outside Telegram (no
 * `initData`, so we can never authenticate against Core). It mirrors
 * {@see ServerDownScreen}: it replaces the whole app so the user never sees a
 * shell full of empty/failed states caused by unauthenticated requests. The copy
 * tells them the app only works inside Telegram and how to open it correctly.
 *
 * Presentational only — no store dependency — so it can gate any entry point
 * (the centralized {@see TelegramAuthGate}) as well as an in-app auth failure.
 */
export function TelegramGateScreen({ onRetry, retrying = false }: TelegramGateScreenProps) {
    return (
        <section id="screen-telegram-gate" className="screen active telegram-gate" dir="rtl">
            <div className="telegram-gate__inner">
                <div className="telegram-gate__icon" aria-hidden="true">
                    <svg viewBox="0 0 96 96" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="48" cy="48" r="34" className="telegram-gate__disc" />
                        <path
                            d="M31 47.5 L67 34 C69 33.2 70.7 34.6 70 37 L64 65 C63.6 66.9 62.3 67.3 60.6 66.4 L51 59.3 L46.4 63.7 C45.8 64.3 45.3 64.8 44.1 64.8 L44.9 54.6 L62 39.1 C62.7 38.5 61.9 38.1 60.9 38.7 L40.2 51.7 L31.5 49 C29.6 48.4 29.6 47.9 31 47.5 Z"
                            className="telegram-gate__paper"
                        />
                    </svg>
                </div>

                <h2 className="telegram-gate__title">لطفاً از داخل تلگرام باز کنید</h2>
                <p className="telegram-gate__desc">
                    این مینی‌اپ فقط از داخل تلگرام در دسترس است. برای ورود، آن را از داخل ربات تلگرام
                    (دکمهٔ منو یا دکمه‌های مینی‌اپ) باز کنید تا هویت شما تأیید شود.
                    اگر مشکل ادامه داشت، یک‌بار ربات را ببندید و دوباره <span dir="ltr">/start</span> بزنید.
                </p>

                {onRetry && (
                    <button
                        type="button"
                        className="telegram-gate__retry"
                        onClick={onRetry}
                        disabled={retrying}
                    >
                        {retrying ? 'در حال بررسی…' : 'بررسی دوباره'}
                    </button>
                )}
            </div>
        </section>
    );
}
