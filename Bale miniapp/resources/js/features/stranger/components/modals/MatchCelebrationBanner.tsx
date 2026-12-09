import {
    closeMatchCelebration,
    openMatchCelebrationChat,
} from '@/features/stranger/controllers/likesController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { IconChat, IconThumbsUp } from '@/components/ui/AppIcon';

export function MatchCelebrationBanner() {
    const celebration = useStrangerStore((s) => s.matchCelebration);

    if (!celebration) {
        return null;
    }

    const ready = celebration.chatSessionId != null && celebration.chatSessionId > 0;

    return (
        <div className="match-celebration" role="status" aria-live="polite">
            <div className="match-celebration__glow" aria-hidden="true" />
            <div className="match-celebration__content">
                <span className="match-celebration__icon" aria-hidden="true">
                    <IconThumbsUp filled width={28} height={28} />
                </span>
                <div className="match-celebration__copy">
                    <strong className="match-celebration__title">مچ شدید!</strong>
                    <span className="match-celebration__body">
                        همدیگه رو لایک کردید — گفتگو آماده‌ست.
                    </span>
                </div>
                <div className="match-celebration__actions">
                    {ready ? (
                        <button
                            type="button"
                            className="btn btn-primary match-celebration__cta"
                            onClick={() => openMatchCelebrationChat()}
                        >
                            <IconChat width={16} height={16} aria-hidden="true" />
                            برو به چت
                        </button>
                    ) : (
                        <span className="match-celebration__cta-skel" aria-busy="true" aria-label="در حال آماده‌سازی چت" />
                    )}
                    <button
                        type="button"
                        className="btn btn-ghost match-celebration__dismiss"
                        onClick={() => closeMatchCelebration()}
                    >
                        بستن
                    </button>
                </div>
            </div>
        </div>
    );
}
