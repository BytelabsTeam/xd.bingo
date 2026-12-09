import {
    closeAlreadyChattingDialog,
    openAlreadyChattingSession,
} from '@/features/stranger/controllers/likesController';
import { getDefaultAvatarUrl } from '@/features/stranger/helpers';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { IconChat, IconThumbsUp } from '@/components/ui/AppIcon';

export function AlreadyChattingDialog() {
    const dialog = useStrangerStore((s) => s.alreadyChattingDialog);

    if (!dialog) {
        return null;
    }

    const name = dialog.displayName || 'این کاربر';
    const avatar = dialog.avatarUrl || getDefaultAvatarUrl();

    return (
        <div
            className="modal-overlay open already-chatting-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="already-chatting-title"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    closeAlreadyChattingDialog(true);
                }
            }}
        >
            <div className="modal-card already-chatting-dialog__card">
                <div className="already-chatting-dialog__hero">
                    <img src={avatar} alt="" className="already-chatting-dialog__avatar" />
                    <span className="already-chatting-dialog__badge" aria-hidden="true">
                        <IconThumbsUp filled width={16} height={16} />
                    </span>
                </div>
                <h2 id="already-chatting-title" className="modal-title">
                    {name} همین الان داره باهات حرف می‌زنه
                </h2>
                <p className="modal-description">
                    ازت خوشش اومده و گفتگویتون از قبل بازه. می‌تونی مستقیم بری تو چت.
                </p>
                <div className="modal-actions">
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={() => openAlreadyChattingSession()}
                    >
                        <IconChat width={18} height={18} aria-hidden="true" />
                        برو به گفتگو
                    </button>
                    <button
                        type="button"
                        className="btn btn-ghost"
                        onClick={() => closeAlreadyChattingDialog(true)}
                    >
                        بعداً
                    </button>
                </div>
            </div>
        </div>
    );
}
