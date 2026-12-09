import {
    confirmFullRestart,
    dismissFullRestartConfirm,
} from '@/features/stranger/controllers/fullRestartController';
import { useStrangerStore } from '../../state/strangerStore';

export function FullRestartConfirmModal() {
    const open = useStrangerStore((s) => s.fullRestartConfirmOpen);

    if (!open) {
        return null;
    }

    return (
        <div
            id="full-restart-confirm-modal"
            className="modal-overlay open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="full-restart-confirm-title"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    dismissFullRestartConfirm();
                }
            }}
        >
            <div className="modal-card">
                <h2 id="full-restart-confirm-title" className="modal-title">شروع مجدد آنبوردینگ؟</h2>
                <p className="modal-description">
                    آنبوردینگ مثل بار اول از صفحه خوش‌آمدگویی شروع می‌شود. نام، جنسیت، تاریخ تولد، محل سکونت، تگ‌ها،
                    متن‌های خود/پارتنر مد نظر و عکس‌ها پاک می‌شوند. گفتگوها و کیف پول تغییر نمی‌کنند.
                </p>
                <div className="modal-actions">
                    <button
                        type="button"
                        className="btn btn-primary"
                        id="btn-full-restart-confirm"
                        onClick={() => confirmFullRestart().catch(() => undefined)}
                    >
                        شروع مجدد
                    </button>
                    <button
                        type="button"
                        className="btn btn-ghost"
                        id="btn-full-restart-cancel"
                        onClick={dismissFullRestartConfirm}
                    >
                        انصراف
                    </button>
                </div>
            </div>
        </div>
    );
}
