import { cn } from '@/lib/utils';

export interface AdminCheckboxOption<T extends string = string> {
    value: T;
    label: string;
}

interface AdminCheckboxGroupProps<T extends string = string> {
    options: AdminCheckboxOption<T>[];
    value: T[];
    onChange: (value: T[]) => void;
    className?: string;
}

export function AdminCheckboxGroup<T extends string = string>({
    options,
    value,
    onChange,
    className,
}: AdminCheckboxGroupProps<T>) {
    const toggle = (optionValue: T, checked: boolean) => {
        onChange(
            checked ? [...value, optionValue] : value.filter((item) => item !== optionValue),
        );
    };

    return (
        <div className={cn('flex flex-wrap gap-2', className)}>
            {options.map((option) => (
                <label
                    key={option.value}
                    className={cn(
                        'flex cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-sm transition-colors',
                        value.includes(option.value)
                            ? 'border-brand bg-brand/10 text-foreground'
                            : 'border-border bg-background text-muted-foreground hover:border-muted-foreground/40',
                    )}
                >
                    <input
                        type="checkbox"
                        className="sr-only"
                        checked={value.includes(option.value)}
                        onChange={(e) => toggle(option.value, e.target.checked)}
                    />
                    {option.label}
                </label>
            ))}
        </div>
    );
}
