import { useEffect, useState, type ReactNode } from 'react';
import { OnboardingXdFace } from './OnboardingXdFace';

/**
 * Onboarding outro. Once the member finishes the last step, a sheet rises from
 * the bottom and walks through three "we're working on it" stages — analysing,
 * searching, preparing — each completing in turn with a smooth check. It is
 * mostly theatre (the real work is Core's behaviour synthesis), but it turns the
 * final wait into a deliberate, reassuring hand-off before the redirect.
 *
 * Timing: the first two stages advance on a fixed beat; the final stage holds
 * until `ready` (Core reports onboarding_completed) so we never redirect early.
 */

const STEP_MS = 1900;
const FINISH_HOLD_MS = 700;

interface Step {
    label: string;
    icon: ReactNode;
}

const STEPS: Step[] = [
    { label: 'در حال تحلیل سلیقهٔ شما', icon: <WaveIcon /> },
    { label: 'جست‌وجوی گزینه‌های مناسب', icon: <SearchIcon /> },
    { label: 'آماده‌سازی یک انتخاب ویژه', icon: <PersonCheckIcon /> },
];

interface FinalizingModalProps {
    /** True once Core confirms onboarding is complete — gates the final stage. */
    ready: boolean;
    /** Fired after the last stage settles; the parent performs the redirect. */
    onDone: () => void;
}

export function FinalizingModal({ ready, onDone }: FinalizingModalProps) {
    // Number of fully-completed stages (0…STEPS.length).
    const [completed, setCompleted] = useState(0);

    // Advance one stage per beat. The final stage is held back until `ready`
    // so the outro can't outrun the backend and bounce the user.
    useEffect(() => {
        if (completed >= STEPS.length) return undefined;
        const isLastStage = completed === STEPS.length - 1;
        if (isLastStage && !ready) return undefined;
        const timer = window.setTimeout(() => setCompleted((c) => c + 1), STEP_MS);
        return () => window.clearTimeout(timer);
    }, [completed, ready]);

    // All stages checked → let the final check breathe, then redirect.
    useEffect(() => {
        if (completed < STEPS.length) return undefined;
        const timer = window.setTimeout(onDone, FINISH_HOLD_MS);
        return () => window.clearTimeout(timer);
    }, [completed, onDone]);

    return (
        <div
            className="ai-ob-finalize ai-ob-finalize--brutal"
            role="dialog"
            aria-modal="true"
            aria-live="polite"
            dir="rtl"
        >
            <div className="ai-ob-finalize__backdrop" />
            <div className="ai-ob-finalize__sheet">
                <div className="ai-ob-finalize__badge" aria-hidden="true">
                    <OnboardingXdFace mode="thinking" />
                </div>

                <p className="ai-ob-finalize__eyebrow">پروفایل تکمیل شد</p>
                <p className="ai-ob-finalize__title">کمی صبر کنید</p>
                <p className="ai-ob-finalize__subtitle">دارم برات همه چیز رو آماده می‌کنم</p>

                <ul className="ai-ob-finalize__steps">
                    {STEPS.map((step, index) => {
                        const state = index < completed ? 'done' : index === completed ? 'active' : 'pending';
                        return (
                            <li
                                key={step.label}
                                className={`ai-ob-finalize__step is-${state}`}
                                style={{ animationDelay: `${index * 100}ms` }}
                            >
                                <span className="ai-ob-finalize__step-icon">
                                    <span className="ai-ob-finalize__step-glyph">{step.icon}</span>
                                    <span className="ai-ob-finalize__step-check" aria-hidden="true">
                                        <CheckIcon />
                                    </span>
                                </span>
                                <span className="ai-ob-finalize__step-label">
                                    {step.label}
                                    {state === 'active' && (
                                        <span className="ai-ob-finalize__dots" aria-hidden="true">
                                            <i />
                                            <i />
                                            <i />
                                        </span>
                                    )}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </div>
    );
}

/* ── Icons (line style, inherit currentColor) ─────────────────────────────── */

function baseSvgProps() {
    return {
        viewBox: '0 0 24 24',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: 2.2,
        strokeLinecap: 'round' as const,
        strokeLinejoin: 'round' as const,
    };
}

function WaveIcon() {
    return (
        <svg {...baseSvgProps()} aria-hidden="true">
            <line x1="4" y1="10" x2="4" y2="14" />
            <line x1="8" y1="6" x2="8" y2="18" />
            <line x1="12" y1="9" x2="12" y2="15" />
            <line x1="16" y1="4" x2="16" y2="20" />
            <line x1="20" y1="10" x2="20" y2="14" />
        </svg>
    );
}

function SearchIcon() {
    return (
        <svg {...baseSvgProps()} aria-hidden="true">
            <circle cx="11" cy="11" r="7" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
            <line x1="11" y1="8" x2="11" y2="14" />
            <line x1="8" y1="11" x2="14" y2="11" />
        </svg>
    );
}

function PersonCheckIcon() {
    return (
        <svg {...baseSvgProps()} aria-hidden="true">
            <path d="M15 20v-1.6A3.4 3.4 0 0 0 11.6 15H6.4A3.4 3.4 0 0 0 3 18.4V20" />
            <circle cx="9" cy="7.5" r="3.6" />
            <polyline points="16 12 18.2 14.2 22 10" />
        </svg>
    );
}

function CheckIcon() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={3} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <polyline points="20 6 9 17 4 12" />
        </svg>
    );
}
