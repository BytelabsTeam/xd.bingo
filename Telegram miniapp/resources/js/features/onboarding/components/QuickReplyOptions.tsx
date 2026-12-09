import { useEffect, useRef } from 'react';

const QUICK_REPLY_LABELS: Record<string, string> = {
    yes: 'درسته',
    no: 'نه',
    ok: 'باشه',
};

export function quickReplyLabel(option: string): string {
    const mapped = QUICK_REPLY_LABELS[option.toLowerCase()];
    if (mapped) {
        return mapped;
    }
    if (option.toLowerCase() === 'yes') {
        return 'درسته';
    }
    return option;
}

export function QuickReplyOptions({
    options,
    disabled,
    onSelect,
}: {
    options: string[];
    disabled: boolean;
    onSelect: (value: string) => void;
}) {
    // Prevent double-tap before React applies `disabled={sending}` — a second
    // ok/باشه would otherwise burn the next tag_collection slot.
    const lockedRef = useRef(false);

    useEffect(() => {
        if (!disabled) {
            lockedRef.current = false;
        }
    }, [disabled, options]);

    if (options.length === 0) {
        return null;
    }

    const handleSelect = (option: string) => {
        if (disabled || lockedRef.current) {
            return;
        }
        lockedRef.current = true;
        onSelect(option);
    };

    return (
        <div className="ai-ob-options" role="group" aria-label="گزینه‌های پاسخ">
            {options.map((option) => (
                <button
                    key={option}
                    type="button"
                    className="ai-ob-option-pill"
                    disabled={disabled}
                    onClick={() => handleSelect(option)}
                >
                    {quickReplyLabel(option)}
                </button>
            ))}
        </div>
    );
}
