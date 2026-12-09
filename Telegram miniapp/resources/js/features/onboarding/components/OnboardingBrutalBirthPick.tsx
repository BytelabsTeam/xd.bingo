import { useState } from 'react';
import { JalaliBirthdayWheel } from '@/components/JalaliBirthdayWheel';
import { jalaliPartsToGregorianDate } from '@/platform/api/coreMappers';
import type { TelegramWebApp } from '@/platform/telegram/types';
import {
    defaultJalaliBirthParts,
    formatJalaliBirthLabel,
    isValidBirthParts,
    type JalaliBirthParts,
} from '../helpers';

interface OnboardingBrutalBirthPickProps {
    webApp: TelegramWebApp;
    disabled?: boolean;
    submitting?: boolean;
    error?: string;
    submitLabel?: string;
    onConfirm: (parts: JalaliBirthParts, gregorianDate: string, displayLabel: string) => void;
}

export function OnboardingBrutalBirthPick({
    webApp,
    disabled,
    submitting,
    error,
    submitLabel = 'ادامه',
    onConfirm,
}: OnboardingBrutalBirthPickProps) {
    const [birthParts, setBirthParts] = useState<JalaliBirthParts>(() => defaultJalaliBirthParts());
    const [localError, setLocalError] = useState('');

    const busy = disabled || submitting;
    const hint = localError || error;

    function handleSubmit() {
        if (busy) {
            return;
        }
        if (!isValidBirthParts(birthParts)) {
            setLocalError('سن باید بین ۱۶ تا ۸۰ سال باشه.');
            return;
        }
        const gregorianDate = jalaliPartsToGregorianDate(birthParts.year, birthParts.month, birthParts.day);
        onConfirm(birthParts, gregorianDate, formatJalaliBirthLabel(birthParts));
    }

    return (
        <div className="ai-ob-brutal-birth">
            <div className="ai-ob-brutal-birth__panel">
                <JalaliBirthdayWheel
                    value={birthParts}
                    onChange={(next) => {
                        setBirthParts(next);
                        setLocalError('');
                    }}
                    disabled={busy}
                    webApp={webApp}
                />
            </div>
            <button
                type="button"
                className="ai-ob-brutal-save"
                disabled={busy || !isValidBirthParts(birthParts)}
                onClick={handleSubmit}
            >
                {submitting ? <span className="ai-ob-cta__spinner" aria-hidden="true" /> : submitLabel}
            </button>
            {hint ? (
                <p className="ai-ob-brutal-birth__hint" role="alert">{hint}</p>
            ) : null}
        </div>
    );
}
