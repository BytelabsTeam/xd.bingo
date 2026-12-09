import { openPlans } from '@/features/stranger/controllers/plansController';
import { openReferral } from '@/features/stranger/controllers/referralController';
import { planGateCopy } from '@/features/stranger/helpers/planGateCopy';
import { useStrangerStore } from '../../state/strangerStore';

/**
 * Shown when a gated action returns plan.access_denied (403) or
 * plan.quota_exceeded (429). Routes to plans or referral for upgrade.
 */
export function PlanGateModal() {
    const open = useStrangerStore((s) => s.planGateOpen);
    const info = useStrangerStore((s) => s.planGateInfo);
    const close = useStrangerStore((s) => s.closePlanGateModal);

    if (!open) {
        return null;
    }

    const copy = planGateCopy(info);

    const goToPlans = () => {
        close();
        openPlans();
    };

    const goToReferral = () => {
        close();
        void openReferral();
    };

    return (
        <div
            id="plan-gate-modal"
            className="modal-overlay open ic-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="plan-gate-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    close();
                }
            }}
        >
            <div className="ic-brutal-card">
                <button
                    type="button"
                    className="ic-brutal-close"
                    aria-label="بستن"
                    onClick={() => close()}
                >
                    <svg
                        viewBox="0 0 24 24"
                        width="18"
                        height="18"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2.4"
                        strokeLinecap="round"
                        aria-hidden="true"
                    >
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>

                <div className="ic-brutal-header">
                    <div className="ic-brutal-heading">
                        <p className="ic-brutal-kicker">{copy.kicker}</p>
                        <h2 id="plan-gate-title" className="ic-brutal-title">
                            {copy.title}
                        </h2>
                    </div>
                </div>

                <p className="ic-brutal-desc">{copy.desc}</p>

                <div className="ic-brutal-actions">
                    <button
                        type="button"
                        className="ic-brutal-btn ic-brutal-btn--primary"
                        onClick={goToPlans}
                    >
                        {copy.primaryLabel}
                    </button>
                    <button
                        type="button"
                        className="ic-brutal-btn ic-brutal-btn--free"
                        onClick={goToReferral}
                    >
                        گرفتن پلن رایگان
                    </button>
                </div>
            </div>
        </div>
    );
}
