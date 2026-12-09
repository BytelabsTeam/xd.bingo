interface GeoLocationPromptScreenProps {
    enabling?: boolean;
    /** After a deny, offer Telegram settings instead of a first-time request. */
    needsSettings?: boolean;
    statusMessage?: string | null;
    onEnable: () => void;
    onSkip: () => void;
}

/**
 * Optional first-run screen asking for Telegram LocationManager access.
 * Skippable — never blocks onboarding or the main app.
 */
export function GeoLocationPromptScreen({
    enabling = false,
    needsSettings = false,
    statusMessage = null,
    onEnable,
    onSkip,
}: GeoLocationPromptScreenProps) {
    return (
        <section id="screen-geo-prompt" className="screen active geo-prompt" dir="rtl">
            <div className="geo-prompt__inner">
                <div className="geo-prompt__visual" aria-hidden="true">
                    <div className="geo-prompt__radar">
                        <span className="geo-prompt__ring geo-prompt__ring--1" />
                        <span className="geo-prompt__ring geo-prompt__ring--2" />
                        <span className="geo-prompt__ring geo-prompt__ring--3" />
                        <span className="geo-prompt__dot geo-prompt__dot--1" />
                        <span className="geo-prompt__dot geo-prompt__dot--2" />
                        <span className="geo-prompt__dot geo-prompt__dot--3" />
                        <span className="geo-prompt__pin">
                            <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M24 6C17.37 6 12 11.5 12 18.4C12 27.2 24 40 24 40C24 40 36 27.2 36 18.4C36 11.5 30.63 6 24 6Z"
                                    fill="#111111"
                                />
                                <circle cx="24" cy="18" r="5.5" fill="#9DFF92" />
                            </svg>
                        </span>
                    </div>
                </div>

                <div className="geo-prompt__copy">
                    <h1 className="geo-prompt__title">
                        برای دیدن افراد نزدیک، موقعیت مکانی را روشن کن
                    </h1>
                    <p className="geo-prompt__desc">
                        موقعیت مکانی کمک می‌کند آدم‌های نزدیک یا کمی دورتر را بهت پیشنهاد بدیم.
                    </p>
                    <p className="geo-prompt__trust">
                        <span className="geo-prompt__trust-icon" aria-hidden="true">
                            <svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <rect x="4" y="9" width="12" height="9" rx="2" stroke="#111" strokeWidth="1.6" />
                                <path
                                    d="M7 9V7.2C7 5.43 8.34 4 10 4C11.66 4 13 5.43 13 7.2V9"
                                    stroke="#111"
                                    strokeWidth="1.6"
                                    strokeLinecap="round"
                                />
                            </svg>
                        </span>
                        موقعیت مکانی دقیقت هیچ‌وقت با کسی به اشتراک گذاشته نمی‌شود.
                    </p>
                </div>

                {statusMessage ? (
                    <p className="geo-prompt__status" role="status">
                        {statusMessage}
                    </p>
                ) : null}

                <div className="geo-prompt__actions">
                    <button
                        type="button"
                        className="geo-prompt__enable"
                        onClick={onEnable}
                        disabled={enabling}
                    >
                        {enabling
                            ? 'در حال دریافت…'
                            : needsSettings
                                ? 'باز کردن تنظیمات تلگرام'
                                : 'روشن کردن موقعیت'}
                    </button>

                    <button
                        type="button"
                        className="geo-prompt__skip"
                        onClick={onSkip}
                        disabled={enabling}
                    >
                        بعداً
                    </button>
                </div>
            </div>
        </section>
    );
}
