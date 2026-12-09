import { useEffect, useRef, useState, type KeyboardEvent, type MouseEvent, type PointerEvent } from 'react';

export function ChatComposer({
    placeholder,
    disabled,
    onSubmit,
    onFocus,
    quickReply,
    variant = 'default',
}: {
    placeholder: string;
    disabled: boolean;
    onSubmit: (text: string) => void;
    onFocus?: () => void;
    quickReply?: {
        label: string;
        disabled?: boolean;
        onClick: () => void;
    };
    variant?: 'default' | 'brutal';
}) {
    const [draft, setDraft] = useState('');
    const inputRef = useRef<HTMLInputElement>(null);
    const wasDisabledRef = useRef(disabled);
    /** Only restore focus after a send if the member already had the keyboard open. */
    const shouldRestoreFocusRef = useRef(false);

    useEffect(() => {
        if (!wasDisabledRef.current && disabled) {
            shouldRestoreFocusRef.current = document.activeElement === inputRef.current;
        }

        if (wasDisabledRef.current && !disabled && shouldRestoreFocusRef.current) {
            inputRef.current?.focus();
            shouldRestoreFocusRef.current = false;
        }

        wasDisabledRef.current = disabled;
    }, [disabled]);

    const submit = () => {
        const value = draft.trim();
        if (!value || disabled) {
            return;
        }
        shouldRestoreFocusRef.current = true;
        setDraft('');
        onSubmit(value);
        inputRef.current?.focus();
    };

    const keepInputFocused = (e: MouseEvent | PointerEvent) => {
        e.preventDefault();
    };

    const handleKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            submit();
        }
    };

    const rootClass = variant === 'brutal'
        ? 'ai-ob-composer ai-ob-composer--brutal'
        : 'ai-ob-composer';

    return (
        <div className={rootClass}>
            {quickReply ? (
                <button
                    type="button"
                    className="ai-ob-composer__quick"
                    disabled={disabled || quickReply.disabled}
                    onClick={quickReply.onClick}
                >
                    {quickReply.label}
                </button>
            ) : null}
            <input
                ref={inputRef}
                type="text"
                className="ai-ob-composer__input"
                placeholder={placeholder}
                value={draft}
                disabled={disabled}
                onChange={(e) => setDraft(e.target.value)}
                onKeyDown={handleKeyDown}
                onFocus={onFocus}
                autoFocus={false}
            />
            <button
                type="button"
                className="ai-ob-composer__send"
                aria-label="ارسال"
                disabled={disabled || !draft.trim()}
                onClick={submit}
                onMouseDown={keepInputFocused}
                onPointerDown={keepInputFocused}
            >
                {variant === 'brutal' ? (
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path
                            d="M22 2 11 13"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                        />
                        <path
                            d="M22 2 15 22l-4-9-9-4 20-7z"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinejoin="round"
                        />
                    </svg>
                ) : (
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M3 11.5L20.5 3L13 20.5L10.5 13L3 11.5Z" fill="currentColor" />
                    </svg>
                )}
            </button>
        </div>
    );
}
