import type { ReactNode } from 'react';

type ProfileCompletionRingProps = {
    percent: number;
    children: ReactNode;
    /** Hide the ring + badge when fully complete. */
    show?: boolean;
};

const SIZE = 138;
const STROKE = 5.5;
const RADIUS = (SIZE - STROKE) / 2;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

export function ProfileCompletionRing({
    percent,
    children,
    show = true,
}: ProfileCompletionRingProps) {
    const clamped = Math.max(0, Math.min(100, percent));
    const offset = CIRCUMFERENCE * (1 - clamped / 100);
    const label = `${clamped.toLocaleString('fa-IR')}٪`;

    if (!show) {
        return <>{children}</>;
    }

    return (
        <span className="ph-completion-ring" aria-hidden={false}>
            <svg
                className="ph-completion-ring__svg"
                width={SIZE}
                height={SIZE}
                viewBox={`0 0 ${SIZE} ${SIZE}`}
                aria-hidden="true"
            >
                <circle
                    className="ph-completion-ring__track"
                    cx={SIZE / 2}
                    cy={SIZE / 2}
                    r={RADIUS}
                    fill="none"
                    strokeWidth={STROKE}
                />
                <circle
                    className="ph-completion-ring__fill"
                    cx={SIZE / 2}
                    cy={SIZE / 2}
                    r={RADIUS}
                    fill="none"
                    strokeWidth={STROKE}
                    strokeDasharray={CIRCUMFERENCE}
                    strokeDashoffset={offset}
                    strokeLinecap="round"
                    transform={`rotate(-90 ${SIZE / 2} ${SIZE / 2})`}
                />
            </svg>
            <span className="ph-completion-ring__avatar">{children}</span>
            <span
                className="ph-completion-ring__badge"
                aria-label={`تکمیل پروفایل ${label}`}
            >
                {label}
            </span>
        </span>
    );
}
