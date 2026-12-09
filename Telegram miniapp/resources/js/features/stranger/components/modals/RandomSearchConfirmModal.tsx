import {
    confirmRandomSearchWithCurrentProfile,
    openRandomSearchEditProfile,
} from '@/features/stranger/controllers/randomSearchController';
import { useStrangerStore } from '../../state/strangerStore';

export function RandomSearchConfirmModal() {
    const open = useStrangerStore((s) => s.randomSearchConfirmOpen);
    const setRandomSearchConfirmOpen = useStrangerStore((s) => s.setRandomSearchConfirmOpen);

    if (!open) {
        return null;
    }

    return (
        <div
            id="random-search-confirm-modal"
            className="modal-overlay open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="random-search-confirm-title"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    setRandomSearchConfirmOpen(false);
                }
            }}
        >
            <div className="modal-card">
                <h2 id="random-search-confirm-title" className="modal-title">با همین پروفایلت وصلت کنم</h2>
                <div className="modal-actions">
                    <button type="button" className="btn btn-primary" id="btn-random-search-confirm-edit" onClick={openRandomSearchEditProfile}>
                        تکمیل پروفایل
                    </button>
                    <button
                        type="button"
                        className="btn btn-ghost"
                        id="btn-random-search-confirm-go"
                        onClick={() => confirmRandomSearchWithCurrentProfile().catch(() => {})}
                    >
                        با همین پروفایل
                    </button>
                </div>
            </div>
        </div>
    );
}
