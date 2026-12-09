import { isTelegramMockMode, setDevTelegramUserId } from '@/platform/telegram/mockTelegramWebApp';
import { useOnboardingStore } from '../state/onboardingStore';
import { clearStartedFlag } from '../controllers/onboardingController';

function DevResetButton() {
    function handleReset() {
        const newId = String(Math.floor(Math.random() * 9_000_000) + 1_000_000);
        setDevTelegramUserId(newId);
        clearStartedFlag(newId);
        window.location.reload();
    }

    return (
        <button
            type="button"
            className="ai-ob-dev-reset"
            onClick={handleReset}
            title="یک user ID تستی جدید بساز"
        >
            ⟳ ریست اکانت تستی
        </button>
    );
}

const HOW_IT_WORKS = [
    'طبیعی چت کن — با کلمات خودت جواب بده یا یکی از گزینه‌ها رو بزن.',
    'بگو کجایی تا بتونیم آدم‌های نزدیک رو تخمین بزنیم.',
    'یک عکس واضح از صورتت بذار تا بقیه بتونن بشناسنت.',
    'از گفتگو شخصیتت رو یاد می‌گیریم — بدون آزمون و پرسشنامه.',
];

export function WelcomeSplash({ onStart, starting }: { onStart: () => void; starting: boolean }) {
    const howItWorksOpen = useOnboardingStore((s) => s.howItWorksOpen);
    const toggleHowItWorks = useOnboardingStore((s) => s.toggleHowItWorks);

    return (
        <div className="ai-ob-splash ai-ob-splash--brutal">
            <div className="ai-ob-splash__card">
                <h2 className="ai-ob-splash__title">سلام ، من XD هستم...</h2>
                <p className="ai-ob-splash__text">
                    اینجام تا کمکت کنم آدم‌هایی رو پیدا کنی که واقعاً بهت می‌خورن —
                    ارزش‌ها، ترجیحات و چیزی که از دوستیابی می‌خوای.
                </p>
                <p className="ai-ob-splash__text">
                    چند سؤال سریع درباره خودت و نوع آدمی که می‌خوای بشناسی.
                    فقط چند دقیقه طول می‌کشه.
                </p>
            </div>

            <button
                type="button"
                className="ai-ob-brutal-save ai-ob-splash__start"
                onClick={onStart}
                disabled={starting}
            >
                {starting ? <span className="ai-ob-cta__spinner" aria-hidden="true" /> : 'شروع'}
            </button>

            <button
                type="button"
                className="ai-ob-splash__how-toggle"
                onClick={toggleHowItWorks}
                aria-expanded={howItWorksOpen}
            >
                چطور کار می‌کنه؟
            </button>

            {howItWorksOpen ? (
                <div className="ai-ob-splash__how">
                    {HOW_IT_WORKS.map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                </div>
            ) : null}

            {isTelegramMockMode() && <DevResetButton />}
        </div>
    );
}
