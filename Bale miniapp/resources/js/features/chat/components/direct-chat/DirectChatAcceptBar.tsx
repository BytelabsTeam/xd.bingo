import { IconClose } from '@/components/ui/AppIcon';
import { acceptDirectChat, rejectDirectChat } from '@/features/chat/controllers/chatController';
import { ChatConfirmSheet } from '@/features/chat/components/ChatConfirmSheet';
import { hapticImpact } from '@/platform/telegram/haptics';
import { useRegisterBackLayer } from '@/platform/telegram/useTelegramBackLayers';
import { useState } from 'react';

interface DirectChatAcceptBarProps {
    sessionId: number;
    partnerName?: string;
}

/**
 * Recipient accept/reject bar while DirectChat gate is pending (contract 5.21.0).
 * Accept is free; reject Ends the session and removes the recipient inbox row.
 */
export function DirectChatAcceptBar({ sessionId, partnerName = 'این آدم' }: DirectChatAcceptBarProps) {
    const [loading, setLoading] = useState<'accept' | 'reject' | null>(null);
    const [rejectOpen, setRejectOpen] = useState(false);

    useRegisterBackLayer(rejectOpen, () => {
        if (loading === 'reject') {
            return;
        }
        setRejectOpen(false);
    });

    const handleAccept = () => {
        if (loading) {
            return;
        }
        setLoading('accept');
        hapticImpact('medium');
        void acceptDirectChat(sessionId)
            .catch(() => {
                /* toast in controller */
            })
            .finally(() => setLoading(null));
    };

    const handleReject = () => {
        if (loading) {
            return;
        }
        setLoading('reject');
        hapticImpact('medium');
        void rejectDirectChat(sessionId)
            .catch(() => {
                /* toast in controller */
            })
            .finally(() => setLoading(null));
    };

    return (
        <>
            <div className="dm-gate-brutal dm-gate-brutal--accept">
                <div className="dm-gate-brutal__card">
                    <p className="dm-gate-brutal__prompt">
                        می‌خوای با <strong>{partnerName}</strong> چت کنی؟
                    </p>
                    <p className="dm-gate-brutal__hint">
                        قبول کنی گفتگو باز می‌شه. رد کنی این درخواست تموم می‌شه.
                    </p>
                    <div className="dm-gate-brutal__actions">
                        <button
                            type="button"
                            className="dm-gate-brutal__btn dm-gate-brutal__btn--no"
                            disabled={loading !== null}
                            onClick={() => setRejectOpen(true)}
                        >
                            {loading === 'reject' ? (
                                <span className="dm-gate-brutal__spinner" aria-hidden="true" />
                            ) : (
                                'خیر'
                            )}
                        </button>
                        <button
                            type="button"
                            className="dm-gate-brutal__btn dm-gate-brutal__btn--yes"
                            disabled={loading !== null}
                            onClick={handleAccept}
                        >
                            {loading === 'accept' ? (
                                <span className="dm-gate-brutal__spinner" aria-hidden="true" />
                            ) : (
                                'بله'
                            )}
                        </button>
                    </div>
                </div>
            </div>

            {rejectOpen ? (
                <ChatConfirmSheet
                    title="این گفتگو رد شود؟"
                    subtitle="گفتگو تمام می‌شود و دیگر در اینباکس دیده نمی‌شود."
                    confirmLabel={loading === 'reject' ? 'در حال انجام…' : 'خیر، رد کن'}
                    cancelLabel="انصراف"
                    icon={<IconClose width={22} height={22} />}
                    confirmDisabled={loading === 'reject'}
                    onCancel={() => {
                        if (loading === 'reject') {
                            return;
                        }
                        setRejectOpen(false);
                    }}
                    onConfirm={handleReject}
                />
            ) : null}
        </>
    );
}
