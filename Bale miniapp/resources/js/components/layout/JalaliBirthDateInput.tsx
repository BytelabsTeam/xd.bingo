import { useEffect, useRef } from 'react';

interface JalaliBirthDateInputProps {
    id: string;
    name?: string;
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    className?: string;
    placeholder?: string;
    'aria-label'?: string;
}

export function JalaliBirthDateInput({
    id,
    name,
    value,
    onChange,
    disabled,
    className = 'birth-date-input',
    placeholder = '۱۳۸۶/۰۵/۱۵',
    'aria-label': ariaLabel = 'تاریخ تولد شمسی',
}: JalaliBirthDateInputProps) {
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        let cancelled = false;

        void import('@/lib/jalali-loader').then(() => {
            if (cancelled) {
                return;
            }
            const lib = window.JalaliBirthDateInput;
            if (lib && inputRef.current) {
                lib.wireInput(id);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [id]);

    return (
        <input
            ref={inputRef}
            id={id}
            name={name}
            type="text"
            className={className}
            inputMode="numeric"
            maxLength={10}
            dir="ltr"
            autoComplete="bday"
            placeholder={placeholder}
            aria-label={ariaLabel}
            value={value}
            disabled={disabled}
            onChange={(e) => onChange(e.target.value)}
        />
    );
}
