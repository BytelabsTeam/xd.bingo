import {
    acceptProfileCompletionNudge,
    dismissProfileCompletionNudge,
} from '@/features/stranger/controllers/profileCompletionNudgeController';
import { useStrangerStore } from '../../state/strangerStore';

export function ProfileCompletionNudgeModal() {
    const open = useStrangerStore((s) => s.profileCompletionNudgeOpen);

    if (!open) {
        return null;
    }

    return (
        <div
            id="profile-completion-nudge-modal"
            className="modal-overlay open pc-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="pc-nudge-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    dismissProfileCompletionNudge();
                }
            }}
        >
            <div className="pc-brutal-card pc-nudge">
                <button
                    type="button"
                    className="pc-brutal-close"
                    aria-label="بستن"
                    onClick={() => dismissProfileCompletionNudge()}
                >
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18" />
                    </svg>
                </button>

                <div className="pc-nudge__body">
                    <div className="pc-nudge__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5.5 19.5c1.2-3.2 3.5-4.8 6.5-4.8s5.3 1.6 6.5 4.8" />
                        </svg>
                    </div>
                    <div className="pc-nudge__copy">
                        <h2 id="pc-nudge-title" className="pc-nudge__title">
                            پروفایلت ناقصه
                        </h2>
                        <p className="pc-nudge__desc">
                            کاملش کن تا تو دیسکاوری بیشتر دیده بشی.
                        </p>
                    </div>
                </div>

                <div className="pc-nudge__actions">
                    <button
                        type="button"
                        className="pc-brutal-btn pc-brutal-btn--primary"
                        onClick={() => {
                            void acceptProfileCompletionNudge();
                        }}
                    >
                        تکمیل پروفایل
                    </button>
                </div>
            </div>
        </div>
    );
}
