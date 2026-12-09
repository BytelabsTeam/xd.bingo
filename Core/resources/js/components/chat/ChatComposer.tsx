import { useEffect, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { CircleStop, Loader2, Mic, Paperclip, Send } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatComposerProps {
    value: string;
    onChange: (value: string) => void;
    onSend: () => void;
    onAttach?: () => void;
    attachLabel?: string;
    attachDisabled?: boolean;
    onVoicePressStart?: (clientX: number) => void;
    onVoicePressMove?: (clientX: number) => void;
    onVoicePressEnd?: () => void;
    voiceRecording?: boolean;
    sending: boolean;
    placeholder: string;
    onEndChat?: () => void;
    endChatLabel?: string;
    disabled?: boolean;
    replyPreview?: React.ReactNode;
    textDirection?: 'ltr' | 'rtl';
}

const MAX_HEIGHT = 132;

const endButtonClass =
    'chat-glass-surface flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-red-600 ring-1 ring-white/25 transition-all duration-200 hover:bg-red-500/15 active:scale-95 dark:text-red-400 dark:ring-white/10';

export function ChatComposer({
    value,
    onChange,
    onSend,
    onAttach,
    attachLabel = 'Attach file',
    attachDisabled = false,
    onVoicePressStart,
    onVoicePressMove,
    onVoicePressEnd,
    voiceRecording = false,
    onEndChat,
    sending,
    placeholder,
    endChatLabel = '',
    disabled = false,
    replyPreview,
    textDirection = 'ltr',
}: ChatComposerProps) {
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const micRef = useRef<HTMLButtonElement>(null);
    const [focused, setFocused] = useState(false);
    const hasText = value.length > 0;
    const canSend = value.trim().length > 0 && !sending && !disabled;
    const hasEndChat = Boolean(onEndChat);
    const canVoice = Boolean(onVoicePressStart) && !hasText && !sending && !disabled;

    const showMiddleEnd = hasEndChat && !focused && !voiceRecording;
    const showRightEnd = hasEndChat && focused && !hasText && !voiceRecording;
    const showRightSend = hasText && !voiceRecording;
    const showRightMic = canVoice && !showRightSend && !showRightEnd;

    useEffect(() => {
        const el = textareaRef.current;
        if (!el) return;
        el.style.height = '0px';
        el.style.height = `${Math.min(el.scrollHeight, MAX_HEIGHT)}px`;
    }, [value]);

    const handleKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            if (canSend) onSend();
        }
    };

    const keepFocusForClick = (e: PointerEvent<HTMLButtonElement>) => {
        e.preventDefault();
    };

    const handleEndChat = () => {
        textareaRef.current?.blur();
        onEndChat?.();
    };

    return (
        <footer className="relative z-10 shrink-0 bg-transparent px-3 pt-2.5 pb-[calc(0.875rem+env(safe-area-inset-bottom,0px))]">
            {replyPreview}
            <div className="flex flex-row items-end gap-2" dir="ltr">
                {onAttach ? (
                    <button
                        type="button"
                        onClick={onAttach}
                        disabled={disabled || sending || attachDisabled || voiceRecording}
                        aria-label={attachLabel}
                        className="chat-glass-surface flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-muted-foreground ring-1 ring-white/25 transition-all duration-200 hover:text-foreground active:scale-95 disabled:opacity-50 dark:ring-white/10"
                    >
                        <Paperclip className="h-5 w-5" />
                    </button>
                ) : null}
                <div
                    className={cn(
                        'chat-glass-surface flex min-h-[44px] min-w-0 flex-1 items-end rounded-[22px] px-4 py-2 ring-1 ring-white/25 transition-shadow duration-200 focus-within:ring-white/40 dark:ring-white/10 dark:focus-within:ring-white/15',
                        voiceRecording && 'ring-red-400/40',
                    )}
                >
                    <textarea
                        ref={textareaRef}
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                        onKeyDown={handleKeyDown}
                        onFocus={() => setFocused(true)}
                        onBlur={() => setFocused(false)}
                        placeholder={voiceRecording ? placeholder : placeholder}
                        rows={1}
                        maxLength={5000}
                        disabled={disabled || voiceRecording}
                        dir={textDirection}
                        className="max-h-[132px] min-h-[24px] w-full flex-1 resize-none bg-transparent text-[15px] leading-6 text-foreground outline-none placeholder:text-muted-foreground disabled:opacity-50"
                    />
                </div>

                {hasEndChat && (
                    <div
                        className={cn(
                            'flex shrink-0 overflow-hidden transition-[width,opacity] duration-300 ease-out',
                            showMiddleEnd ? 'w-11 opacity-100' : 'pointer-events-none w-0 opacity-0',
                        )}
                        aria-hidden={!showMiddleEnd}
                    >
                        <button
                            type="button"
                            onPointerDown={keepFocusForClick}
                            onClick={handleEndChat}
                            tabIndex={showMiddleEnd ? 0 : -1}
                            aria-label={endChatLabel}
                            className={endButtonClass}
                        >
                            <CircleStop className="h-5 w-5 shrink-0" />
                        </button>
                    </div>
                )}

                {showRightEnd ? (
                    <button
                        type="button"
                        onPointerDown={keepFocusForClick}
                        onClick={handleEndChat}
                        aria-label={endChatLabel}
                        className={endButtonClass}
                    >
                        <CircleStop className="h-5 w-5 shrink-0" />
                    </button>
                ) : showRightMic ? (
                    <button
                        ref={micRef}
                        type="button"
                        aria-label={placeholder}
                        className={cn(
                            'flex h-11 w-11 shrink-0 items-center justify-center rounded-full transition-all duration-200',
                            voiceRecording
                                ? 'scale-110 bg-red-500 text-white shadow-md shadow-red-500/30'
                                : 'chat-glass-surface text-brand ring-1 ring-white/25 active:scale-95 dark:ring-white/10',
                        )}
                        onPointerDown={(e) => {
                            e.preventDefault();
                            e.currentTarget.setPointerCapture(e.pointerId);
                            onVoicePressStart?.(e.clientX);
                        }}
                        onPointerMove={(e) => {
                            if (!voiceRecording) return;
                            onVoicePressMove?.(e.clientX);
                        }}
                    >
                        <Mic className="h-5 w-5" />
                    </button>
                ) : showRightSend ? (
                    <button
                        type="button"
                        onClick={onSend}
                        disabled={!canSend}
                        aria-label={placeholder}
                        className={cn(
                            'flex h-11 w-11 shrink-0 items-center justify-center rounded-full transition-all duration-200',
                            canSend
                                ? 'scale-100 bg-brand/90 text-white shadow-md shadow-brand/30 ring-1 ring-brand/25 backdrop-blur-md hover:bg-brand active:scale-95'
                                : 'chat-glass-surface scale-95 text-muted-foreground ring-1 ring-white/25 dark:ring-white/10',
                        )}
                    >
                        {sending ? (
                            <Loader2 className="h-5 w-5 animate-spin" />
                        ) : (
                            <Send className="h-5 w-5" />
                        )}
                    </button>
                ) : null}
            </div>
        </footer>
    );
}
