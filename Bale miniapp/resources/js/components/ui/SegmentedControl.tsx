import type { ReactNode } from 'react';

interface SegmentedControlProps<T extends string> {
    items: { id: T; label: string }[];
    value: T;
    onChange: (value: T) => void;
    className?: string;
}

export function SegmentedControl<T extends string>({
    items,
    value,
    onChange,
    className = '',
}: SegmentedControlProps<T>) {
    return (
        <div className={`segmented ${className}`.trim()} role="tablist">
            {items.map((item) => (
                <button
                    key={item.id}
                    type="button"
                    role="tab"
                    aria-selected={value === item.id}
                    className={`segmented__item${value === item.id ? ' segmented__item--active' : ''}`}
                    onClick={() => onChange(item.id)}
                >
                    {item.label}
                </button>
            ))}
        </div>
    );
}
