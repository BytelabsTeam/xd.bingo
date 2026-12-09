import { CHAT_OPENERS } from '@/lib/openers';

interface OpenerChipsProps {
    /** Called with the chosen opener text — the caller drops it into its input. */
    onPick: (text: string) => void;
    disabled?: boolean;
    className?: string;
    /** When set, the chip whose text matches is marked selected. */
    selected?: string;
}

/**
 * A compact row of tappable "ice-breaker" chips (see {@link CHAT_OPENERS}).
 * Presentational only: it never sends — picking simply hands the text back so the
 * user can review/edit before sending.
 */
export function OpenerChips({ onPick, disabled, className, selected }: OpenerChipsProps) {
    return (
        <div className={`opener-chips${className ? ` ${className}` : ''}`} role="group" aria-label="پیام‌های آماده">
            {CHAT_OPENERS.map((text) => {
                const isSelected = selected === text;
                return (
                    <button
                        key={text}
                        type="button"
                        className={`opener-chip${isSelected ? ' is-selected' : ''}`}
                        disabled={disabled}
                        aria-pressed={isSelected}
                        onClick={() => onPick(text)}
                    >
                        {text}
                    </button>
                );
            })}
        </div>
    );
}
