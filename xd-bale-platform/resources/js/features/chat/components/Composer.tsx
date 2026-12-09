import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type CSSProperties,
    type MouseEvent,
    type PointerEvent,
} from 'react';
import { IconPaperPlane, IconTrash } from '@/components/ui/AppIcon';
import { formatDuration, inferMediaKind } from '../lib/format';
import { useVoiceRecorder } from '../hooks/useVoiceRecorder';
import { OpenerChips } from '@/components/ui/OpenerChips';
import type { ChatMessage, MediaViewMode } from '../types';

interface PendingMedia {
    file: File;
    kind: 'Image' | 'Voice' | 'Video' | 'Document';
    previewUrl: string;
}

interface ComposerProps {
    sessionId: number;
    replyTo: ChatMessage | null;
    editingMessage?: ChatMessage | null;
    onCancelReply: () => void;
    onCancelEdit?: () => void;
    onSendText: (body: string) => void;
    onEditText?: (body: string) => void;
    onEditEmpty?: () => void;
    onSendMedia: (args: {
        file: File;
        kind: 'Image' | 'Voice' | 'Video' | 'Document';
        caption?: string;
        mediaViewMode?: MediaViewMode;
        mediaViewDurationSeconds?: number;
    }) => void;
    disabled?: boolean;
    /** Show ready-made openers above the input (a fresh, empty thread). */
    showOpeners?: boolean;
    /** Fired when the input gains focus so the page can keep messages visible above the keyboard. */
    onFocus?: () => void;
    /** Debounced typing indicator for contract 2.13 `client-typing`. */
    onTypingChange?: (isTyping: boolean) => void;
}

const TIMED_DURATIONS = [30, 10, 5, 3];
/** Grow the composer textarea up to this many lines, then scroll inside. */
const COMPOSER_MAX_LINES = 4;
/** Slide left past this (px) while holding → cancel on release. */
const VOICE_CANCEL_PX = 72;
/** Slide up past this (px) while holding → lock recording. */
const VOICE_LOCK_PX = 56;
/** Drops shorter than this are discarded (accidental taps). */
const VOICE_MIN_MS = 700;

type VoiceUiMode = 'idle' | 'holding' | 'locked';

/** Corner radius steps as the input grows past a single line. */
function composerRadiusForLines(lines: number): string {
    if (lines <= 1) {
        return '999px';
    }
    // 2 → 22px, 3 → 18px, 4 → 14px — less capsule, more rounded rect
    return `${Math.max(14, 26 - (lines - 1) * 4)}px`;
}

function autosizeComposerInput(el: HTMLTextAreaElement | null) {
    if (!el) {
        return;
    }
    const style = getComputedStyle(el);
    const lineHeight = Number.parseFloat(style.lineHeight) || 22;
    const paddingY =
        (Number.parseFloat(style.paddingTop) || 0) + (Number.parseFloat(style.paddingBottom) || 0);
    const borderY =
        (Number.parseFloat(style.borderTopWidth) || 0) + (Number.parseFloat(style.borderBottomWidth) || 0);
    const minHeight = Number.parseFloat(style.minHeight) || lineHeight + paddingY + borderY;
    const maxHeight = paddingY + borderY + lineHeight * COMPOSER_MAX_LINES;

    el.style.height = '0px';
    const next = Math.min(Math.max(el.scrollHeight, minHeight), maxHeight);
    el.style.height = `${next}px`;
    el.style.overflowY = el.scrollHeight > maxHeight + 1 ? 'auto' : 'hidden';

    const contentHeight = Math.max(next - paddingY - borderY, lineHeight);
    const lines = Math.min(
        COMPOSER_MAX_LINES,
        Math.max(1, Math.round(contentHeight / lineHeight)),
    );
    el.style.borderRadius = composerRadiusForLines(lines);
    el.dataset.composerLines = String(lines);
}

function IconPaperclip() {
    return (
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
        </svg>
    );
}

function IconSend() {
    return <IconPaperPlane width={24} height={24} />;
}

function IconMic() {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="M12 19v3" />
            <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
            <rect x="9" y="2" width="6" height="13" rx="3" />
        </svg>
    );
}

function IconLock() {
    return (
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.25" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <rect x="4" y="11" width="16" height="10" rx="2" />
            <path d="M8 11V8a4 4 0 0 1 8 0v3" />
        </svg>
    );
}

export function Composer({
    sessionId: _sessionId,
    replyTo,
    editingMessage = null,
    onCancelReply,
    onCancelEdit,
    onSendText,
    onEditText,
    onEditEmpty,
    onSendMedia,
    disabled,
    showOpeners,
    onFocus,
    onTypingChange,
}: ComposerProps) {
    const [text, setText] = useState('');
    const [pending, setPending] = useState<PendingMedia | null>(null);
    const [caption, setCaption] = useState('');
    const [viewMode, setViewMode] = useState<MediaViewMode>('Normal');
    const [duration, setDuration] = useState(5);
    const [voiceUi, setVoiceUi] = useState<VoiceUiMode>('idle');
    const [dragX, setDragX] = useState(0);
    const [dragY, setDragY] = useState(0);
    const [cancelHot, setCancelHot] = useState(false);
    const [lockHot, setLockHot] = useState(false);

    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const inputRef = useRef<HTMLTextAreaElement | null>(null);
    const voice = useVoiceRecorder();
    const typingTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const typingActiveRef = useRef(false);
    const typingRefreshRef = useRef<ReturnType<typeof setInterval> | null>(null);

    const voiceUiRef = useRef<VoiceUiMode>('idle');
    const voiceStartRef = useRef<{ x: number; y: number; at: number } | null>(null);
    const voiceEndingRef = useRef(false);
    const voiceArmedRef = useRef(false);
    const cancelHotRef = useRef(false);
    const lockHotRef = useRef(false);
    const activePointerRef = useRef<number | null>(null);
    /** Finger lifted while waiting on mic permission — continue in locked mode after grant. */
    const pendingReleaseRef = useRef<'none' | 'up'>('none');

    const setVoiceMode = useCallback((mode: VoiceUiMode) => {
        voiceUiRef.current = mode;
        setVoiceUi(mode);
    }, []);

    const resetVoiceDrag = useCallback(() => {
        setDragX(0);
        setDragY(0);
        setCancelHot(false);
        setLockHot(false);
        cancelHotRef.current = false;
        lockHotRef.current = false;
        voiceStartRef.current = null;
        activePointerRef.current = null;
    }, []);

    const stopTyping = () => {
        if (typingTimerRef.current) {
            clearTimeout(typingTimerRef.current);
            typingTimerRef.current = null;
        }
        if (typingRefreshRef.current) {
            clearInterval(typingRefreshRef.current);
            typingRefreshRef.current = null;
        }
        if (typingActiveRef.current) {
            typingActiveRef.current = false;
            onTypingChange?.(false);
        }
    };

    const bumpTyping = () => {
        if (disabled || !onTypingChange) {
            return;
        }
        if (!typingActiveRef.current) {
            typingActiveRef.current = true;
            onTypingChange(true);
            typingRefreshRef.current = setInterval(() => onTypingChange(true), 2000);
        }
        if (typingTimerRef.current) {
            clearTimeout(typingTimerRef.current);
        }
        typingTimerRef.current = setTimeout(() => stopTyping(), 1500);
    };

    useEffect(() => () => stopTyping(), []);

    useEffect(() => {
        autosizeComposerInput(inputRef.current);
    }, [text, editingMessage?.id]);

    useEffect(() => {
        if (!editingMessage) {
            return;
        }
        setText(editingMessage.body ?? '');
        requestAnimationFrame(() => {
            const el = inputRef.current;
            if (!el) {
                return;
            }
            el.focus();
            const len = el.value.length;
            el.setSelectionRange(len, len);
            autosizeComposerInput(el);
        });
    }, [editingMessage?.id, editingMessage?.client_message_id]);

    const pickOpener = (opener: string) => {
        setText(opener);
        bumpTyping();
        requestAnimationFrame(() => {
            autosizeComposerInput(inputRef.current);
            inputRef.current?.focus();
        });
    };

    const submitText = () => {
        const body = text.trim();
        if (editingMessage) {
            stopTyping();
            if (!body) {
                onEditEmpty?.();
                return;
            }
            onEditText?.(body);
            setText('');
            requestAnimationFrame(() => {
                autosizeComposerInput(inputRef.current);
                inputRef.current?.focus();
            });
            return;
        }
        if (!body) {
            return;
        }
        stopTyping();
        onSendText(body);
        setText('');
        // Keep the soft keyboard open after send (mobile / Telegram WebView).
        requestAnimationFrame(() => {
            autosizeComposerInput(inputRef.current);
            inputRef.current?.focus();
        });
    };

    /** Prevent the send button from stealing focus from the textarea on tap. */
    const keepInputFocused = (e: MouseEvent | PointerEvent) => {
        e.preventDefault();
    };

    const onFilePicked = (file: File | undefined) => {
        if (!file) {
            return;
        }
        const kind = inferMediaKind(file);
        if (kind === 'Image') {
            // Images get the display-mode + caption modal.
            setPending({ file, kind, previewUrl: URL.createObjectURL(file) });
            setCaption('');
            setViewMode('Normal');
            setDuration(5);
            return;
        }
        // Video / document: send straight away.
        onSendMedia({ file, kind });
    };

    const confirmImage = () => {
        if (!pending) {
            return;
        }
        onSendMedia({
            file: pending.file,
            kind: pending.kind,
            caption: caption.trim() || undefined,
            mediaViewMode: viewMode,
            mediaViewDurationSeconds: viewMode === 'TimedCountdown' ? duration : undefined,
        });
        URL.revokeObjectURL(pending.previewUrl);
        setPending(null);
        setCaption('');
    };

    const cancelImage = () => {
        if (pending) {
            URL.revokeObjectURL(pending.previewUrl);
        }
        setPending(null);
        setCaption('');
    };

    const finishVoiceCancel = useCallback(() => {
        voiceArmedRef.current = false;
        pendingReleaseRef.current = 'none';
        voice.cancel();
        setVoiceMode('idle');
        resetVoiceDrag();
        voiceEndingRef.current = false;
    }, [resetVoiceDrag, setVoiceMode, voice]);

    const finishVoiceSend = useCallback(async () => {
        if (voiceEndingRef.current) {
            return;
        }
        voiceEndingRef.current = true;
        const startedAt = voiceStartRef.current?.at ?? 0;
        const elapsed = startedAt > 0 ? Date.now() - startedAt : VOICE_MIN_MS;
        if (elapsed < VOICE_MIN_MS) {
            finishVoiceCancel();
            return;
        }
        const file = await voice.stop();
        voiceArmedRef.current = false;
        pendingReleaseRef.current = 'none';
        setVoiceMode('idle');
        resetVoiceDrag();
        voiceEndingRef.current = false;
        if (file) {
            onSendMedia({ file, kind: 'Voice' });
        }
    }, [finishVoiceCancel, onSendMedia, resetVoiceDrag, setVoiceMode, voice]);

    const updateVoiceDrag = useCallback((clientX: number, clientY: number) => {
        if (voiceUiRef.current !== 'holding' || !voiceStartRef.current) {
            return;
        }
        // Mic sits on the right (composer is LTR): left = cancel, up = lock.
        const rawLeft = voiceStartRef.current.x - clientX;
        const rawUp = voiceStartRef.current.y - clientY;
        const left = Math.max(0, rawLeft);
        const up = Math.max(0, rawUp);

        // Prefer the dominant gesture axis so diagonal moves don't fight.
        let nextX = 0;
        let nextY = 0;
        if (left >= up) {
            nextX = -Math.min(left, VOICE_CANCEL_PX * 1.35);
        } else {
            nextY = -Math.min(up, VOICE_LOCK_PX * 1.35);
        }

        const nextCancel = left >= VOICE_CANCEL_PX && left >= up;
        const nextLock = up >= VOICE_LOCK_PX && up > left;
        cancelHotRef.current = nextCancel;
        lockHotRef.current = nextLock;
        setDragX(nextX);
        setDragY(nextY);
        setCancelHot(nextCancel);
        setLockHot(nextLock);
    }, []);

    const handleVoicePointerUp = useCallback(() => {
        if (voiceUiRef.current !== 'holding') {
            return;
        }
        // Still waiting on getUserMedia / MediaRecorder — defer until armed.
        if (!voiceArmedRef.current) {
            pendingReleaseRef.current = 'up';
            return;
        }
        if (cancelHotRef.current) {
            finishVoiceCancel();
            return;
        }
        if (lockHotRef.current) {
            setVoiceMode('locked');
            resetVoiceDrag();
            return;
        }
        void finishVoiceSend();
    }, [finishVoiceCancel, finishVoiceSend, resetVoiceDrag, setVoiceMode]);

    useEffect(() => {
        if (voiceUi !== 'holding') {
            return;
        }
        const onMove = (e: globalThis.PointerEvent) => {
            if (activePointerRef.current != null && e.pointerId !== activePointerRef.current) {
                return;
            }
            updateVoiceDrag(e.clientX, e.clientY);
        };
        const onUp = (e: globalThis.PointerEvent) => {
            if (activePointerRef.current != null && e.pointerId !== activePointerRef.current) {
                return;
            }
            handleVoicePointerUp();
        };
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onUp);
        return () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);
        };
    }, [handleVoicePointerUp, updateVoiceDrag, voiceUi]);

    // Permission denied / start failure → drop the hold UI.
    useEffect(() => {
        if ((voiceUi === 'holding' || voiceUi === 'locked') && voice.error) {
            voiceArmedRef.current = false;
            pendingReleaseRef.current = 'none';
            setVoiceMode('idle');
            resetVoiceDrag();
        }
    }, [resetVoiceDrag, setVoiceMode, voice.error, voiceUi]);

    const startVoiceHold = async (e: PointerEvent<HTMLButtonElement>) => {
        if (disabled || editingMessage || text.trim() || voiceUiRef.current !== 'idle') {
            return;
        }
        e.preventDefault();
        try {
            e.currentTarget.setPointerCapture(e.pointerId);
        } catch {
            // Some WebViews reject capture; window listeners still cover move/up.
        }
        activePointerRef.current = e.pointerId;
        voiceStartRef.current = { x: e.clientX, y: e.clientY, at: Date.now() };
        voiceEndingRef.current = false;
        voiceArmedRef.current = false;
        pendingReleaseRef.current = 'none';
        cancelHotRef.current = false;
        lockHotRef.current = false;
        setDragX(0);
        setDragY(0);
        setCancelHot(false);
        setLockHot(false);
        setVoiceMode('holding');
        stopTyping();

        const ok = await voice.start();
        if (!ok || voiceUiRef.current !== 'holding') {
            voiceArmedRef.current = false;
            pendingReleaseRef.current = 'none';
            if (voiceUiRef.current !== 'idle') {
                finishVoiceCancel();
            }
            return;
        }

        voiceArmedRef.current = true;
        voiceStartRef.current = {
            x: voiceStartRef.current?.x ?? 0,
            y: voiceStartRef.current?.y ?? 0,
            at: Date.now(),
        };
        // Finger usually lifts while Telegram's mic prompt is open. Keep recording
        // in locked mode so the grant isn't thrown away (and TG won't re-prompt).
        if (pendingReleaseRef.current === 'up') {
            pendingReleaseRef.current = 'none';
            setVoiceMode('locked');
            resetVoiceDrag();
        }
    };
    const canShowMic = !editingMessage && !text.trim();
    const isRecordingUi = voiceUi === 'holding' || voiceUi === 'locked';

    return (
        <>
            {pending ? (
                <div className="chat-send-modal" onClick={cancelImage}>
                    <div className="chat-send-modal__panel" onClick={(e) => e.stopPropagation()}>
                        <button
                            type="button"
                            className="chat-send-modal__close"
                            onClick={cancelImage}
                            aria-label="بستن"
                        >
                            ✕
                        </button>

                        <div className="chat-send-modal__header">
                            <span className="chat-send-modal__badge" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                                    <rect x="3" y="3" width="18" height="18" rx="3" />
                                    <circle cx="9" cy="9" r="1.8" />
                                    <path d="m21 15-4.2-4.2a2 2 0 0 0-2.8 0L5 20" />
                                </svg>
                            </span>
                            <div className="chat-send-modal__heading">
                                <div className="chat-send-modal__title">ارسال تصویر</div>
                                <div className="chat-send-modal__subtitle">حالت نمایش و توضیح رو انتخاب کن</div>
                            </div>
                        </div>

                        <div className="chat-send-modal__preview-wrap">
                            <img className="chat-send-modal__preview" src={pending.previewUrl} alt="preview" />
                        </div>

                        <div className="chat-send-modal__section">حالت نمایش</div>
                        <div className="chat-send-modal__modes" role="group" aria-label="حالت نمایش">
                            <button
                                type="button"
                                className={`chat-mode-pill${viewMode === 'Normal' ? ' is-active' : ''}`}
                                onClick={() => setViewMode('Normal')}
                            >
                                عادی
                            </button>
                            <button
                                type="button"
                                className={`chat-mode-pill${viewMode === 'TimedCountdown' ? ' is-active' : ''}`}
                                onClick={() => setViewMode('TimedCountdown')}
                            >
                                زمان‌دار
                            </button>
                            <button
                                type="button"
                                className={`chat-mode-pill${viewMode === 'ViewOnce' ? ' is-active' : ''}`}
                                onClick={() => setViewMode('ViewOnce')}
                            >
                                یک‌بار مصرف
                            </button>
                        </div>

                        {viewMode === 'TimedCountdown' ? (
                            <div className="chat-send-modal__durations" role="group" aria-label="مدت زمان">
                                {TIMED_DURATIONS.map((d) => (
                                    <button
                                        key={d}
                                        type="button"
                                        className={`chat-dur-pill${duration === d ? ' is-active' : ''}`}
                                        onClick={() => setDuration(d)}
                                    >
                                        {d}s
                                    </button>
                                ))}
                            </div>
                        ) : null}

                        <input
                            className="chat-send-modal__caption"
                            placeholder="افزودن توضیح…"
                            value={caption}
                            onChange={(e) => setCaption(e.target.value)}
                        />

                        <div className="chat-send-modal__actions">
                            <button type="button" className="chat-send-modal__send" onClick={confirmImage}>
                                ارسال
                            </button>
                            <button type="button" className="chat-send-modal__cancel" onClick={cancelImage}>
                                انصراف
                            </button>
                        </div>
                    </div>
                </div>
            ) : null}

            {editingMessage ? (
                <div className="chat-composer__reply">
                    <div>
                        <span className="chat-composer__reply-label">ویرایش پیام</span>
                        <span className="chat-composer__reply-body">
                            {editingMessage.body?.trim()
                                ? editingMessage.body.slice(0, 80)
                                : editingMessage.content_type === 'Media'
                                  ? 'رسانه'
                                  : '…'}
                        </span>
                    </div>
                    <button
                        type="button"
                        className="chat-composer__icon-btn"
                        onClick={() => {
                            setText('');
                            onCancelEdit?.();
                        }}
                        aria-label="لغو ویرایش"
                    >
                        ✕
                    </button>
                </div>
            ) : replyTo && !isRecordingUi ? (
                <div className="chat-composer__reply">
                    <span>پاسخ به: {replyTo.body ? replyTo.body.slice(0, 40) : 'رسانه'}</span>
                    <button type="button" className="chat-composer__icon-btn" onClick={onCancelReply} aria-label="cancel reply">
                        ✕
                    </button>
                </div>
            ) : null}
            {showOpeners && !text.trim() && !replyTo && !editingMessage && !isRecordingUi ? (
                <OpenerChips
                    className="opener-chips--composer"
                    onPick={pickOpener}
                    disabled={disabled}
                />
            ) : null}

            <div
                className={[
                    'chat-composer',
                    'chat-composer--brutal',
                    isRecordingUi ? 'is-recording' : '',
                    voiceUi === 'locked' ? 'is-voice-locked' : '',
                    cancelHot ? 'is-cancel-hot' : '',
                    lockHot ? 'is-lock-hot' : '',
                ]
                    .filter(Boolean)
                    .join(' ')}
                style={
                    {
                        '--voice-level': String(voice.level),
                        '--voice-drag-x': `${dragX}px`,
                        '--voice-drag-y': `${dragY}px`,
                    } as CSSProperties
                }
            >
                {isRecordingUi ? (
                    <button
                        type="button"
                        className={`chat-composer__trash-btn${cancelHot || voiceUi === 'locked' ? ' is-armed' : ''}`}
                        onClick={voiceUi === 'locked' ? finishVoiceCancel : undefined}
                        aria-label="حذف پیام صوتی"
                        disabled={voiceUi === 'holding'}
                        tabIndex={voiceUi === 'locked' ? 0 : -1}
                    >
                        <IconTrash width={22} height={22} />
                    </button>
                ) : !editingMessage ? (
                    <button
                        type="button"
                        className="chat-composer__icon-btn"
                        onClick={() => fileInputRef.current?.click()}
                        aria-label="پیوست"
                        disabled={disabled}
                    >
                        <IconPaperclip />
                    </button>
                ) : null}

                <div className="chat-composer__center">
                    <textarea
                        ref={inputRef}
                        className={`chat-composer__input${isRecordingUi ? ' is-hiding' : ''}`}
                        placeholder={editingMessage ? 'پیام رو ویرایش کن…' : 'پیامت رو بنویس...'}
                        value={text}
                        rows={1}
                        onChange={(e) => {
                            const next = e.target.value;
                            setText(next);
                            autosizeComposerInput(e.target);
                            if (editingMessage) {
                                return;
                            }
                            if (next.trim()) {
                                bumpTyping();
                            } else {
                                stopTyping();
                            }
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && !e.shiftKey) {
                                e.preventDefault();
                                submitText();
                            }
                        }}
                        disabled={disabled || isRecordingUi}
                        onFocus={onFocus}
                        aria-hidden={isRecordingUi}
                        tabIndex={isRecordingUi ? -1 : 0}
                    />
                    <div className={`chat-composer__rec-bar${isRecordingUi ? ' is-visible' : ''}`} aria-live="polite">
                        <span className="chat-composer__rec-dot" aria-hidden="true" />
                        <span className="chat-composer__rec-time">{formatDuration(voice.seconds)}</span>
                        <span className="chat-composer__rec-hint">
                            {voiceUi === 'locked'
                                ? 'قفل شد — ارسال یا حذف'
                                : cancelHot
                                  ? 'ول کن تا حذف بشه'
                                  : lockHot
                                    ? 'ول کن تا قفل بشه'
                                    : 'بکش چپ: حذف · بالا: قفل'}
                        </span>
                    </div>
                </div>

                <div className="chat-composer__action-wrap">
                    {voiceUi === 'holding' ? (
                        <div className={`chat-composer__lock-hint${lockHot ? ' is-hot' : ''}`} aria-hidden="true">
                            <IconLock />
                        </div>
                    ) : null}

                    {canShowMic || isRecordingUi ? (
                        <button
                            type="button"
                            className={[
                                'chat-composer__mic-btn',
                                isRecordingUi ? 'is-recording' : '',
                                voiceUi === 'locked' ? 'is-send' : '',
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            onPointerDown={(e) => {
                                if (voiceUi === 'locked' || !canShowMic) {
                                    return;
                                }
                                void startVoiceHold(e);
                            }}
                            onClick={() => {
                                if (voiceUi === 'locked') {
                                    void finishVoiceSend();
                                }
                            }}
                            onContextMenu={(e) => e.preventDefault()}
                            aria-label={
                                voiceUi === 'locked'
                                    ? 'ارسال ویس'
                                    : isRecordingUi
                                      ? 'در حال ضبط'
                                      : 'نگه‌دار برای ضبط ویس'
                            }
                            disabled={disabled && !isRecordingUi}
                        >
                            {voiceUi === 'locked' ? <IconSend /> : <IconMic />}
                            {voiceUi === 'holding' ? (
                                <>
                                    <span className="chat-composer__mic-ring chat-composer__mic-ring--outer" aria-hidden="true" />
                                    <span className="chat-composer__mic-ring chat-composer__mic-ring--inner" aria-hidden="true" />
                                </>
                            ) : null}
                        </button>
                    ) : (
                        <button
                            type="button"
                            className="chat-composer__send-btn"
                            onClick={submitText}
                            onMouseDown={keepInputFocused}
                            onPointerDown={keepInputFocused}
                            aria-label={editingMessage ? 'ذخیره ویرایش' : 'ارسال'}
                            disabled={disabled}
                        >
                            <IconSend />
                        </button>
                    )}
                </div>

                <input
                    ref={fileInputRef}
                    type="file"
                    accept="image/*,video/*"
                    hidden
                    onChange={(e) => {
                        onFilePicked(e.target.files?.[0]);
                        e.target.value = '';
                    }}
                />
            </div>

            {voice.error && voiceUi === 'idle' ? (
                <div className="chat-composer__voice-error" role="alert">
                    {voice.error}
                </div>
            ) : null}
        </>
    );
}
