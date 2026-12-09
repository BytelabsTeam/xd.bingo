import { useEffect, useRef, useState, type KeyboardEvent, type MouseEvent, type PointerEvent } from 'react';
import type { AiOnboardingChoiceOption } from '@/platform/api/types';
import { assembleChoiceMessage, isGenericTagAck } from '../helpers';

export function OnboardingChoiceOptions({
    options,
    disabled,
    onSubmit,
    onFocus,
}: {
    options: AiOnboardingChoiceOption[];
    disabled: boolean;
    onSubmit: (message: string) => void;
    onFocus?: () => void;
}) {
    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const [customOpen, setCustomOpen] = useState(false);
    const [customText, setCustomText] = useState('');
    const [localError, setLocalError] = useState('');
    const inputRef = useRef<HTMLInputElement>(null);
    const lockedRef = useRef(false);

    useEffect(() => {
        setSelectedIds([]);
        setCustomOpen(false);
        setCustomText('');
        setLocalError('');
        lockedRef.current = false;
    }, [options]);

    useEffect(() => {
        if (!disabled) {
            lockedRef.current = false;
        }
    }, [disabled]);

    useEffect(() => {
        if (customOpen && !disabled) {
            inputRef.current?.focus();
            onFocus?.();
        }
    }, [customOpen, disabled, onFocus]);

    const toggle = (id: string) => {
        if (disabled) {
            return;
        }
        setLocalError('');
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id],
        );
    };

    const canSend =
        selectedIds.length > 0 || customText.trim() !== '';

    const submit = () => {
        if (disabled || !canSend || lockedRef.current) {
            return;
        }
        const message = assembleChoiceMessage(options, selectedIds, customText);
        if (message.trim() === '') {
            return;
        }
        // Custom-only «باشه» would burn the step the same way as the ok button.
        if (selectedIds.length === 0 && isGenericTagAck(message)) {
            setLocalError('لطفاً از گزینه‌ها انتخاب کن یا جواب واقعی بنویس.');
            return;
        }
        lockedRef.current = true;
        setLocalError('');
        onSubmit(message);
        setSelectedIds([]);
        setCustomOpen(false);
        setCustomText('');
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

    return (
        <div className="ai-ob-choices" role="group" aria-label="گزینه‌های پاسخ">
            <div className="ai-ob-choices__chips">
                {options.map((option) => {
                    const selected = selectedIds.includes(option.id);
                    return (
                        <button
                            key={option.id}
                            type="button"
                            className={`ai-ob-choice-chip${selected ? ' ai-ob-choice-chip--on' : ''}`}
                            disabled={disabled}
                            aria-pressed={selected}
                            onClick={() => toggle(option.id)}
                        >
                            {option.label}
                        </button>
                    );
                })}
                <button
                    type="button"
                    className={`ai-ob-choice-chip ai-ob-choice-chip--custom${customOpen ? ' ai-ob-choice-chip--on' : ''}`}
                    disabled={disabled}
                    aria-pressed={customOpen}
                    onClick={() => setCustomOpen((open) => !open)}
                >
                    خودت بنویس
                </button>
            </div>

            {customOpen && (
                <div className="ai-ob-composer ai-ob-choices__composer">
                    <input
                        ref={inputRef}
                        className="ai-ob-composer__input"
                        type="text"
                        value={customText}
                        disabled={disabled}
                        placeholder="پیام بنویسید..."
                        enterKeyHint="send"
                        autoComplete="off"
                        onChange={(e) => {
                            setCustomText(e.target.value);
                            setLocalError('');
                        }}
                        onKeyDown={handleKeyDown}
                        onFocus={onFocus}
                    />
                </div>
            )}

            {localError ? (
                <p className="ai-ob-choices__error" role="alert">{localError}</p>
            ) : null}

            <button
                type="button"
                className="ai-ob-choices__send"
                disabled={disabled || !canSend}
                onMouseDown={keepInputFocused}
                onPointerDown={keepInputFocused}
                onClick={submit}
            >
                ارسال
            </button>
        </div>
    );
}
