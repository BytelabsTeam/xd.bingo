import { useEffect, useRef, useState } from 'react';
import { OpenerChips } from '@/components/ui/OpenerChips';
import { DIRECT_MESSAGE_MAX_LENGTH } from '@/features/stranger/controllers/directMessageController';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { resendDirectMessage } from '@/features/chat/controllers/chatController';
import { hapticImpact } from '@/platform/telegram/haptics';
import { useRegisterBackLayer } from '@/platform/telegram/useTelegramBackLayers';

export const DIRECT_MESSAGE_RESEND_CTA_LABEL = 'پیام مستقیم';

interface DirectMessageResendBarProps {
    sessionId: number;
    partnerVerified?: boolean;
    partnerName?: string;
    disabled?: boolean;
    onSent?: () => void;
}

/**
 * Pending DirectChat follow-up (contract 5.21.0 — show_resend_cta).
 * Tapping «پیام مستقیم» expands this footer card into the compose form
 * (no separate modal overlay).
 */
export function DirectMessageResendBar({
    sessionId,
    partnerVerified = false,
    partnerName = 'طرف مقابل',
    disabled = false,
    onSent,
}: DirectMessageResendBarProps) {
    const [composing, setComposing] = useState(false);
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);
    const textareaRef = useRef<HTMLTextAreaElement | null>(null);

    useRegisterBackLayer(composing, () => {
        if (sending) {
            return;
        }
        setBody('');
        setComposing(false);
    });

    useEffect(() => {
        if (!composing) {
            return;
        }
        const id = window.setTimeout(() => textareaRef.current?.focus(), 40);
        return () => window.clearTimeout(id);
    }, [composing]);

    const canSend = body.trim().length > 0 && !sending;

    const closeCompose = () => {
        if (sending) {
            return;
        }
        setBody('');
        setComposing(false);
    };

    const submit = () => {
        if (!canSend) {
            return;
        }
        setSending(true);
        void resendDirectMessage(sessionId, body)
            .then((ok) => {
                if (ok) {
                    setBody('');
                    setComposing(false);
                    onSent?.();
                }
            })
            .finally(() => setSending(false));
    };

    if (!composing) {
        return (
            <div className="dm-gate-brutal dm-gate-brutal--resend">
                <div className="dm-gate-brutal__card">
                    <p className="dm-gate-brutal__waiting" role="status">
                        منتظر پاسخ <strong>{partnerName}</strong> هستی
                    </p>
                    <p className="dm-gate-brutal__hint">
                        تا وقتی قبول نکنه فقط می‌تونی دوباره پیام مستقیم بفرستی.
                    </p>
                    <button
                        type="button"
                        className="dm-gate-brutal__btn dm-gate-brutal__btn--cta"
                        disabled={disabled}
                        onClick={() => {
                            hapticImpact('light');
                            setComposing(true);
                        }}
                    >
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                            <path d="M21 15a4 4 0 0 1-4 4H7l-4 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z" />
                            <path d="M8 10h8" />
                            <path d="M8 14h5" />
                        </svg>
                        <span>{DIRECT_MESSAGE_RESEND_CTA_LABEL}</span>
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="dm-gate-brutal dm-gate-brutal--compose" role="form" aria-labelledby="dm-resend-title">
            <div className="dm-gate-brutal__card dm-gate-brutal__card--compose">
                <div className="dm-gate-brutal__compose-head">
                    <div className="dm-gate-brutal__compose-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                            <path d="M21 15a4 4 0 0 1-4 4H7l-4 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z" />
                            <path d="M8 10h8" />
                            <path d="M8 14h5" />
                        </svg>
                    </div>
                    <div className="dm-gate-brutal__compose-copy">
                        <h2 id="dm-resend-title" className="dm-gate-brutal__compose-title">پیام مستقیم</h2>
                        <p className="dm-gate-brutal__compose-sub">
                            تا وقتی طرف قبول نکنه، هر پیام مستقیم دوباره هزینه داره.
                        </p>
                    </div>
                </div>

                <div className="dm-gate-brutal__compose-openers">
                    <span className="dm-gate-brutal__compose-label">پیام‌های آماده</span>
                    <OpenerChips
                        className="dm-gate-brutal__chips"
                        onPick={setBody}
                        disabled={sending}
                    />
                </div>

                <div className="dm-gate-brutal__compose-field">
                    <label htmlFor="dm-resend-inline-body" className="dm-gate-brutal__compose-label">
                        متن پیام
                    </label>
                    <textarea
                        id="dm-resend-inline-body"
                        ref={textareaRef}
                        className="dm-gate-brutal__textarea"
                        placeholder="پیام خودت را بنویس..."
                        value={body}
                        maxLength={DIRECT_MESSAGE_MAX_LENGTH}
                        rows={4}
                        disabled={sending}
                        onChange={(e) => setBody(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && canSend) {
                                e.preventDefault();
                                submit();
                            }
                        }}
                    />
                </div>

                <div className="dm-gate-brutal__compose-actions">
                    <button
                        type="button"
                        className="dm-gate-brutal__btn dm-gate-brutal__btn--yes"
                        disabled={!canSend}
                        onClick={submit}
                    >
                        {sending ? (
                            <>
                                <span className="dm-gate-brutal__spinner" aria-hidden="true" />
                                در حال ارسال…
                            </>
                        ) : (
                            <>
                                ارسال پیام
                            </>
                        )}
                    </button>
                    <button
                        type="button"
                        className="dm-gate-brutal__btn dm-gate-brutal__btn--no"
                        disabled={sending}
                        onClick={closeCompose}
                    >
                        انصراف
                    </button>
                </div>
            </div>
        </div>
    );
}
