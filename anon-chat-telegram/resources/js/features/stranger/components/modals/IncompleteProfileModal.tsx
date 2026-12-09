import { sendPendingLikeAnyway } from '@/features/stranger/controllers/likesController';
import { openIncompleteProfileEdit } from '@/features/stranger/controllers/randomSearchController';
import { useStrangerStore } from '../../state/strangerStore';

export function IncompleteProfileModal() {
    const open = useStrangerStore((s) => s.incompleteProfileOpen);
    const setIncompleteProfileOpen = useStrangerStore((s) => s.setIncompleteProfileOpen);

    if (!open) {
        return null;
    }

    return (
        <div
            id="incomplete-profile-modal"
            className="modal-overlay open ip-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="incomplete-profile-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    setIncompleteProfileOpen(false);
                }
            }}
        >
            <div className="ip-brutal-card ip-nudge">
                <button
                    type="button"
                    className="ip-brutal-close"
                    aria-label="بستن"
                    onClick={() => setIncompleteProfileOpen(false)}
                >
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18" />
                    </svg>
                </button>

                <div className="ip-nudge__body">
                    <div className="ip-nudge__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5.5 19.5c1.2-3.2 3.5-4.8 6.5-4.8s5.3 1.6 6.5 4.8" />
                        </svg>
                    </div>
                    <div className="ip-nudge__copy">
                        <h2 id="incomplete-profile-title" className="ip-brutal-card__title">
                            پروفایلت ناقصه
                        </h2>
                        <p className="ip-brutal-card__desc">
                            کاملش کن تا تو دیسکاوری بیشتر دیده بشی.
                        </p>
                    </div>
                </div>

                <div className="ip-brutal-card__actions">
                    <button
                        type="button"
                        className="ip-brutal-card__btn ip-brutal-card__btn--primary"
                        id="btn-modal-complete-profile"
                        onClick={openIncompleteProfileEdit}
                    >
                        تکمیل پروفایل
                    </button>
                    <button
                        type="button"
                        className="ip-brutal-card__btn ip-brutal-card__btn--ghost"
                        id="btn-modal-send-anyway"
                        onClick={() => sendPendingLikeAnyway().catch(() => {})}
                    >
                        با همین پروفایل
                    </button>
                </div>
            </div>
        </div>
    );
}
