import { isAppDebug } from '@/platform/miniappConfig';
import { useOnboardingStore } from '../state/onboardingStore';

interface Props {
    busy?: boolean;
    onRetry: () => void;
}

function RetryIcon({ spinning }: { spinning: boolean }) {
    return (
        <svg
            className={`ai-ob-retry-btn__icon${spinning ? ' ai-ob-retry-btn__icon--spin' : ''}`}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="M21 12a9 9 0 1 1-2.64-6.36" />
            <polyline points="21 3 21 9 15 9" />
        </svg>
    );
}

export function RequestRetryPrompt({ busy = false, onRetry }: Props) {
    const retryErrorDebug = useOnboardingStore((s) => s.retryErrorDebug);

    return (
        <div className="ai-ob-retry-prompt">
            <button
                type="button"
                className={`ai-ob-retry-btn${busy ? ' ai-ob-retry-btn--busy' : ''}`}
                onClick={onRetry}
                disabled={busy}
            >
                <RetryIcon spinning={busy} />
                <span>تلاش مجدد</span>
            </button>
            {isAppDebug() && retryErrorDebug ? (
                <pre className="ai-ob-retry-debug" dir="ltr">{retryErrorDebug}</pre>
            ) : null}
        </div>
    );
}
