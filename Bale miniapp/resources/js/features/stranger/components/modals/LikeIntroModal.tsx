import {
    closeLikeIntro,
    confirmLikeIntroAndSend,
} from '@/features/stranger/controllers/likesController';
import { useStrangerStore } from '../../state/strangerStore';
import { IconDiscover, IconThumbsUp } from '@/components/ui/AppIcon';

export function LikeIntroModal() {
    const pendingUserId = useStrangerStore((s) => s.likeIntroPendingUserId);

    if (pendingUserId == null) {
        return null;
    }

    return (
        <div
            id="like-intro-modal"
            className="modal-overlay open li-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="like-intro-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget) {
                    closeLikeIntro();
                }
            }}
        >
            <div className="li-brutal-card">
                <button
                    type="button"
                    className="li-brutal-close"
                    aria-label="بستن"
                    onClick={() => closeLikeIntro()}
                >
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>

                <div className="li-brutal-header">
                    <div className="li-brutal-icon" aria-hidden="true">
                        <IconThumbsUp filled width={24} height={24} />
                    </div>
                    <div className="li-brutal-heading">
                        <h2 id="like-intro-title" className="li-brutal-title">
                            لایک چطور کار می‌کنه؟
                        </h2>
                        <p className="li-brutal-subtitle">
                            دو نکته کوتاه قبل از اولین لایک
                        </p>
                    </div>
                </div>

                <ul className="li-brutal-points">
                    <li className="li-brutal-point">
                        <span className="li-brutal-point-icon li-brutal-point-icon--learn" aria-hidden="true">
                            <IconDiscover filled width={16} height={16} />
                        </span>
                        <span className="li-brutal-point-text">
                            با هر لایک، بهتر یاد می‌گیرم چه کسایی رو دوست داری و همون‌ها رو بیشتر نشونت می‌دم.
                        </span>
                    </li>
                    <li className="li-brutal-point">
                        <span className="li-brutal-point-icon li-brutal-point-icon--like" aria-hidden="true">
                            <IconThumbsUp filled width={15} height={15} />
                        </span>
                        <span className="li-brutal-point-text">
                            اگه اون هم تو رو لایک کنه، همدیگه رو پسندیدید — من شما رو به هم وصل می‌کنم.
                        </span>
                    </li>
                </ul>

                <div className="li-brutal-actions">
                    <button
                        type="button"
                        className="li-brutal-btn li-brutal-btn--primary"
                        id="btn-like-intro-confirm"
                        onClick={() => confirmLikeIntroAndSend().catch(() => {})}
                    >
                        <IconThumbsUp filled width={18} height={18} aria-hidden="true" />
                        باشه، لایک می‌زنم
                    </button>
                    <button
                        type="button"
                        className="li-brutal-btn li-brutal-btn--ghost"
                        onClick={() => closeLikeIntro()}
                    >
                        بعداً
                    </button>
                </div>
            </div>
        </div>
    );
}
