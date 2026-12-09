import { useEffect, useState } from 'react';
import type { ReferralMilestoneKey, ReferralRewardsSummary } from '@/platform/api/types';
import {
    isReferralLadderComplete,
    milestoneMarkerState,
    REFERRAL_ONBOARDING_NOTICE,
    referralFillPercent,
    referralPlanLabel,
    referralProgressCta,
    referralQualifiedCountLabel,
} from '../helpers/referralMilestoneProgress';

const STEPS: Array<{
    key: ReferralMilestoneKey;
    threshold: number;
    durationLabel: string;
}> = [
    { key: 'pro', threshold: 5, durationLabel: '۱ ماه' },
    { key: 'plus', threshold: 10, durationLabel: '۱ ماه' },
    { key: 'ultra', threshold: 20, durationLabel: '۱ ماه' },
];

export function ReferralMilestoneProgress({
    summary,
    loading = false,
}: {
    summary: ReferralRewardsSummary | null;
    loading?: boolean;
}) {
    const qualifiedCount = summary?.qualified_count ?? 0;
    const targetFill = referralFillPercent(qualifiedCount);
    const complete = isReferralLadderComplete(summary);
    const cta = referralProgressCta(summary);
    const milestones = summary?.milestones ?? [];
    const nextKey = summary?.next_milestone?.milestone_key ?? null;

    const [fill, setFill] = useState(0);

    useEffect(() => {
        const frame = requestAnimationFrame(() => setFill(targetFill));
        return () => cancelAnimationFrame(frame);
    }, [targetFill]);

    return (
        <section
            className={`fr-ms${complete ? ' fr-ms--complete' : ''}`}
            id="referral-milestone-progress"
            aria-label="پیشرفت پاداش دعوت"
        >
            <header className="fr-ms__head">
                <div className="fr-ms__score">
                    <span className="fr-ms__score-value" id="referral-qualified-count">
                        {loading && !summary
                            ? '…'
                            : Math.max(0, qualifiedCount).toLocaleString('fa-IR')}
                    </span>
                    <span className="fr-ms__score-label">دعوت موفق</span>
                </div>
                <p
                    className={`fr-ms__cta${complete ? ' fr-ms__cta--done' : ''}`}
                    id="referral-milestone-cta"
                >
                    {loading && !summary ? 'در حال بارگذاری…' : cta}
                </p>
            </header>

            <div className="fr-ms__path" dir="rtl">
                <div
                    className="fr-ms__rail"
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={20}
                    aria-valuenow={Math.min(20, qualifiedCount)}
                    aria-label={referralQualifiedCountLabel(qualifiedCount)}
                >
                    <span className="fr-ms__rail-fill" style={{ width: `${fill}%` }}>
                        <span className="fr-ms__rail-shine" aria-hidden="true" />
                    </span>
                </div>

                <ol className="fr-ms__steps">
                    {STEPS.map((step, index) => {
                        const state = milestoneMarkerState(milestones, step.key);
                        const reached = qualifiedCount >= step.threshold || state.claimed;
                        const isNext = !complete && (nextKey === step.key || (!nextKey && !reached && index === 0));
                        const inviteCount = step.threshold.toLocaleString('fa-IR');

                        return (
                            <li
                                key={step.key}
                                className={[
                                    'fr-ms__step',
                                    `fr-ms__step--${step.key}`,
                                    reached ? 'is-reached' : '',
                                    state.claimed ? 'is-claimed' : '',
                                    state.granted ? 'is-granted' : '',
                                    isNext ? 'is-next' : '',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                data-milestone={step.key}
                            >
                                <div className="fr-ms__node" aria-hidden="true">
                                    <span className="fr-ms__node-ring" />
                                    <span className="fr-ms__node-core">
                                        {reached ? (
                                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none">
                                                <path
                                                    d="M5 12.5l4.2 4.2L19 7"
                                                    stroke="currentColor"
                                                    strokeWidth="2.8"
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                />
                                            </svg>
                                        ) : (
                                            inviteCount
                                        )}
                                    </span>
                                </div>
                                <div className="fr-ms__step-copy" dir="rtl">
                                    <strong className="fr-ms__step-plan">
                                        {referralPlanLabel(step.key)}
                                    </strong>
                                    <span className="fr-ms__step-meta">
                                        <span className="fr-ms__step-meta-line">
                                            {inviteCount}
                                            {'\u00a0'}
                                            دعوت
                                        </span>
                                        <span className="fr-ms__step-meta-line">
                                            {step.durationLabel}
                                        </span>
                                    </span>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            </div>

            <p className="fr-ms__hint" id="referral-onboarding-notice">
                {REFERRAL_ONBOARDING_NOTICE}
            </p>
        </section>
    );
}
