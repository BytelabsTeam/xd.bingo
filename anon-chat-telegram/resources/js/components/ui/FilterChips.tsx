import type { ReactNode } from 'react';

interface FilterChip {
    id: string;
    label: string;
    count?: number;
    icon?: ReactNode;
}

interface FilterChipsProps {
    chips: FilterChip[];
    activeId: string;
    onChange: (id: string) => void;
}

export function FilterChips({ chips, activeId, onChange }: FilterChipsProps) {
    return (
        <div className="chips-row" role="tablist">
            {chips.map((chip) => (
                <button
                    key={chip.id}
                    type="button"
                    role="tab"
                    aria-selected={activeId === chip.id}
                    className={`chip${activeId === chip.id ? ' chip--active' : ''}`}
                    onClick={() => onChange(chip.id)}
                >
                    {chip.icon}
                    {chip.label}
                    {chip.count !== undefined ? (
                        <span className="chip__badge">{chip.count.toLocaleString('fa-IR')}</span>
                    ) : null}
                </button>
            ))}
        </div>
    );
}
