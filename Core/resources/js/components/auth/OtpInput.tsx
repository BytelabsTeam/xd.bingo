import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type ClipboardEvent,
    type KeyboardEvent,
} from 'react';
import { cn } from '@/lib/utils';

const OTP_LENGTH = 5;

interface OtpInputProps {
    value: string;
    onChange: (value: string) => void;
    onComplete?: (value: string) => void;
    disabled?: boolean;
    autoFocus?: boolean;
}

export function OtpInput({ value, onChange, onComplete, disabled, autoFocus }: OtpInputProps) {
    const inputRefs = useRef<Array<HTMLInputElement | null>>([]);
    const digits = value.padEnd(OTP_LENGTH, ' ').slice(0, OTP_LENGTH).split('');

    const focusIndex = (index: number) => {
        const clamped = Math.max(0, Math.min(OTP_LENGTH - 1, index));
        inputRefs.current[clamped]?.focus();
        inputRefs.current[clamped]?.select();
    };

    const emitChange = useCallback(
        (nextDigits: string[]) => {
            const next = nextDigits.join('').replace(/\s/g, '').slice(0, OTP_LENGTH);
            onChange(next);
            if (next.length === OTP_LENGTH) {
                onComplete?.(next);
            }
        },
        [onChange, onComplete],
    );

    useEffect(() => {
        if (autoFocus) {
            focusIndex(0);
        }
    }, [autoFocus]);

    const handleDigitChange = (index: number, digit: string) => {
        const cleaned = digit.replace(/\D/g, '');
        const nextDigits = [...digits.map((d) => (d === ' ' ? '' : d))];

        if (cleaned.length > 1) {
            const pasted = cleaned.slice(0, OTP_LENGTH - index);
            for (let i = 0; i < pasted.length; i += 1) {
                nextDigits[index + i] = pasted[i];
            }
            emitChange(nextDigits);
            focusIndex(index + pasted.length);
            return;
        }

        if (cleaned === '') {
            nextDigits[index] = '';
            emitChange(nextDigits);
            return;
        }

        nextDigits[index] = cleaned;
        emitChange(nextDigits);
        if (index < OTP_LENGTH - 1) {
            focusIndex(index + 1);
        }
    };

    const handleKeyDown = (index: number, event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Backspace') {
            const current = digits[index] === ' ' ? '' : digits[index];
            if (current === '' && index > 0) {
                event.preventDefault();
                const nextDigits = [...digits.map((d) => (d === ' ' ? '' : d))];
                nextDigits[index - 1] = '';
                emitChange(nextDigits);
                focusIndex(index - 1);
            }
        }

        if (event.key === 'ArrowLeft' && index > 0) {
            event.preventDefault();
            focusIndex(index - 1);
        }

        if (event.key === 'ArrowRight' && index < OTP_LENGTH - 1) {
            event.preventDefault();
            focusIndex(index + 1);
        }
    };

    const handlePaste = (event: ClipboardEvent<HTMLInputElement>) => {
        event.preventDefault();
        const pasted = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, OTP_LENGTH);
        if (!pasted) {
            return;
        }
        const nextDigits = pasted.split('');
        emitChange(nextDigits);
        focusIndex(Math.min(pasted.length, OTP_LENGTH - 1));
    };

    return (
        <div className="flex justify-center gap-2" dir="ltr">
            {Array.from({ length: OTP_LENGTH }).map((_, index) => (
                <input
                    key={index}
                    ref={(el) => {
                        inputRefs.current[index] = el;
                    }}
                    type="text"
                    inputMode="numeric"
                    autoComplete={index === 0 ? 'one-time-code' : 'off'}
                    maxLength={OTP_LENGTH}
                    disabled={disabled}
                    dir="ltr"
                    value={digits[index] === ' ' ? '' : digits[index]}
                    onChange={(event) => handleDigitChange(index, event.target.value)}
                    onKeyDown={(event) => handleKeyDown(index, event)}
                    onPaste={handlePaste}
                    className={cn(
                        'h-12 w-11 rounded-xl border border-border bg-card text-center text-lg font-semibold text-foreground',
                        'focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand/20',
                        'disabled:cursor-not-allowed disabled:opacity-50',
                    )}
                    aria-label={`Digit ${index + 1}`}
                />
            ))}
        </div>
    );
}
