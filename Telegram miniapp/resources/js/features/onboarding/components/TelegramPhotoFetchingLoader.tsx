/**
 * Footer loader while Telegram profile photos are being fetched for the
 * onboarding photo step — replaces the empty composer so the wait feels alive.
 */
export function TelegramPhotoFetchingLoader() {
    return (
        <div
            className="ai-ob-tg-fetch"
            role="status"
            aria-live="polite"
            aria-busy="true"
            aria-label="در حال گرفتن عکس پروفایل تلگرام"
        >
            <div className="ai-ob-tg-fetch__visual" aria-hidden="true">
                <span className="ai-ob-tg-fetch__ring ai-ob-tg-fetch__ring--outer" />
                <span className="ai-ob-tg-fetch__ring ai-ob-tg-fetch__ring--inner" />

                <div className="ai-ob-tg-fetch__stack">
                    <span className="ai-ob-tg-fetch__frame ai-ob-tg-fetch__frame--back" />
                    <span className="ai-ob-tg-fetch__frame ai-ob-tg-fetch__frame--mid" />
                    <span className="ai-ob-tg-fetch__frame ai-ob-tg-fetch__frame--front">
                        <svg viewBox="0 0 24 24" width="28" height="28" fill="none">
                            <path
                                d="M4.5 8.5h2.1l1.2-2.2h8.4l1.2 2.2h2.1A1.8 1.8 0 0 1 21.3 10.3v7.4a1.8 1.8 0 0 1-1.8 1.8H4.5a1.8 1.8 0 0 1-1.8-1.8v-7.4a1.8 1.8 0 0 1 1.8-1.8Z"
                                stroke="currentColor"
                                strokeWidth="1.8"
                                strokeLinejoin="round"
                            />
                            <circle
                                cx="12"
                                cy="13.6"
                                r="3.2"
                                stroke="currentColor"
                                strokeWidth="1.8"
                            />
                        </svg>
                    </span>
                </div>

                <span className="ai-ob-tg-fetch__spark ai-ob-tg-fetch__spark--a" />
                <span className="ai-ob-tg-fetch__spark ai-ob-tg-fetch__spark--b" />
                <span className="ai-ob-tg-fetch__spark ai-ob-tg-fetch__spark--c" />
            </div>

            <div className="ai-ob-tg-fetch__copy">
                <p className="ai-ob-tg-fetch__title">
                    در حال گرفتن عکس پروفایل تلگرامت
                </p>
                <p className="ai-ob-tg-fetch__sub">
                    یه کم صبر کن، الان برات میاریم…
                </p>
                <span className="ai-ob-tg-fetch__dots" aria-hidden="true">
                    <i />
                    <i />
                    <i />
                </span>
            </div>
        </div>
    );
}
