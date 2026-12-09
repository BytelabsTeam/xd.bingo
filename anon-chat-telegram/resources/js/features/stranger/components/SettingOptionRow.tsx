import type { ReactNode } from 'react';

interface SettingOptionRowProps {
    icon?: ReactNode;
    label: string;
    selected: boolean;
    onSelect: () => void;
    disabled?: boolean;
}

export function SettingOptionRow({
    icon,
    label,
    selected,
    onSelect,
    disabled,
}: SettingOptionRowProps) {
    return (
        <button
            type="button"
            className={`settings-option${selected ? ' settings-option--selected' : ''}`}
            onClick={onSelect}
            aria-pressed={selected}
            disabled={disabled}
        >
            {icon ? <span className="settings-option__icon">{icon}</span> : null}
            <span className="settings-option__label">{label}</span>
            <span className={`settings-option__check${selected ? ' is-visible' : ''}`} aria-hidden="true">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none">
                    <path
                        d="M5.5 12.5l4.2 4.2L18.5 7.5"
                        stroke="currentColor"
                        strokeWidth="2.25"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                </svg>
            </span>
        </button>
    );
}
