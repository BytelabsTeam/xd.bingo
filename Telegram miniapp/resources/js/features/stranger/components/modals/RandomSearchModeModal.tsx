import { executeRandomSearchJoin } from '@/features/stranger/controllers/randomSearchController';
import { useStrangerStore } from '../../state/strangerStore';
import { VerifiedBadge } from '../VerifiedBadge';

export function RandomSearchModeModal() {
    const open = useStrangerStore((s) => s.randomSearchModeOpen);
    const setRandomSearchModeOpen = useStrangerStore((s) => s.setRandomSearchModeOpen);

    if (!open) {
        return null;
    }
    const normalCostLabel = 'رایگان';
    const verifiedCostLabel = 'رایگان';

    return (
        <div
            id="random-search-mode-modal"
            className="modal-overlay open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="random-search-mode-title"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    setRandomSearchModeOpen(false);
                }
            }}
        >
            <div className="modal-card">
                <h2 id="random-search-mode-title" className="modal-title">بین چه افرادی جستجو کنم؟</h2>
                <p className="modal-description">می‌تونی جستجو بین همه بزنی یا فقط با افراد تیک‌آبی وصل بشی.</p>
                <div className="modal-actions">
                    <button
                        type="button"
                        className="btn btn-primary random-btns"
                        id="btn-random-mode-normal"
                        onClick={() => executeRandomSearchJoin(false).catch(() => {})}
                    >
                        <span className="random-mode-price" id="random-mode-normal-cost">{normalCostLabel}</span>
                        <span className="random-mode-btn-content">
                            <span>جستجوی بین همه</span>
                        </span>
                    </button>
                    <button
                        type="button"
                        className="btn btn-verified-search random-btns"
                        id="btn-random-mode-verified"
                        onClick={() => executeRandomSearchJoin(true).catch(() => {})}
                    >
                        <span className="random-mode-price" id="random-mode-verified-cost">{verifiedCostLabel}</span>
                        <span className="random-mode-btn-content">
                            <span>جستجو بین افراد احراز شده</span>
                            <span className="verified-badge-wrap">
                                <VerifiedBadge />
                            </span>
                        </span>
                    </button>
                </div>
            </div>
        </div>
    );
}
