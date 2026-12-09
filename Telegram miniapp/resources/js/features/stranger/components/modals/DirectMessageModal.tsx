import {
    closeDirectMessageModal,
    DIRECT_MESSAGE_MAX_LENGTH,
    sendDirectMessage,
} from '@/features/stranger/controllers/directMessageController';
import { OpenerChips } from '@/components/ui/OpenerChips';
import { useStrangerStore } from '../../state/strangerStore';

export function DirectMessageModal() {
    const open = useStrangerStore((s) => s.directMessageOpen);
    const target = useStrangerStore((s) => s.directMessageTarget);
    const body = useStrangerStore((s) => s.directMessageBody);
    const sending = useStrangerStore((s) => s.directMessageSending);
    const setDirectMessageBody = useStrangerStore((s) => s.setDirectMessageBody);
    const showToast = useStrangerStore((s) => s.showToast);

    if (!open || !target) {
        return null;
    }

    const canSend = body.trim().length > 0 && !sending;

    const onSubmit = () => {
        sendDirectMessage().catch((err) => {
            showToast(err instanceof Error ? err.message : 'خطا در ارسال پیام', 'error');
        });
    };

    return (
        <div
            id="direct-message-modal"
            className="modal-overlay open dm-brutal-overlay"
            role="dialog"
            aria-modal="true"
            aria-labelledby="direct-message-title"
            dir="rtl"
            onClick={(e) => {
                if (e.target === e.currentTarget && !sending) {
                    closeDirectMessageModal();
                }
            }}
        >
            <div className="dm-brutal-card">
                <button
                    type="button"
                    className="dm-brutal-close"
                    aria-label="بستن"
                    disabled={sending}
                    onClick={closeDirectMessageModal}
                >
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18" />
                        <line x1="6" y1="6" x2="18" y2="18" />
                    </svg>
                </button>

                <header className="dm-brutal-header">
                    <div className="dm-brutal-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M21 15a4 4 0 0 1-4 4H7l-4 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z" />
                            <path d="M8 10h8" />
                            <path d="M8 14h5" />
                        </svg>
                    </div>
                    <div className="dm-brutal-heading">
                        <h2 id="direct-message-title" className="dm-brutal-title">پیام مستقیم</h2>
                        <p className="dm-brutal-subtitle">
                            برای <strong>{target.displayName}</strong> بعد از قبول، چت باز می‌شه.
                        </p>
                    </div>
                </header>

                <div className="dm-brutal-compose">
                    <textarea
                        id="direct-message-body"
                        className="dm-brutal-textarea"
                        placeholder="پیام خودت را بنویس..."
                        aria-label="متن پیام"
                        value={body}
                        maxLength={DIRECT_MESSAGE_MAX_LENGTH}
                        rows={4}
                        disabled={sending}
                        onChange={(e) => setDirectMessageBody(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && canSend) {
                                e.preventDefault();
                                onSubmit();
                            }
                        }}
                    />

                    <OpenerChips
                        className="dm-brutal-chips opener-chips--composer"
                        onPick={setDirectMessageBody}
                        disabled={sending}
                        selected={body}
                    />
                </div>

                <div className="dm-brutal-actions">
                    <button
                        type="button"
                        className="dm-brutal-btn dm-brutal-btn--primary"
                        disabled={!canSend}
                        onClick={onSubmit}
                    >
                        {sending ? (
                            <>
                                <span className="dm-brutal-spinner" aria-hidden="true" />
                                در حال ارسال…
                            </>
                        ) : (
                            <>
                                ارسال پیام
                            </>
                        )}
                    </button>
                </div>
            </div>
        </div>
    );
}
