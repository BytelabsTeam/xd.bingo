import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { AiOnboardingLookingForOptions, LookingFor } from '@/types/api';
import { cn } from '@/lib/utils';

interface OnboardingLookingForChipsProps {
    selection: AiOnboardingLookingForOptions;
    disabled?: boolean;
    onSubmit: (lookingFor: LookingFor) => void;
}

export function OnboardingLookingForChips({
    selection,
    disabled = false,
    onSubmit,
}: OnboardingLookingForChipsProps) {
    const { t } = useTranslation();
    const [selected, setSelected] = useState<LookingFor | null>(null);

    const canSubmit = useMemo(() => selected != null, [selected]);

    const handleContinue = () => {
        if (!canSubmit || disabled || selected == null) {
            return;
        }
        onSubmit(selected);
        setSelected(null);
    };

    if (selection.options.length === 0) {
        return null;
    }

    return (
        <div className="z-10 shrink-0 space-y-2 px-3 pb-2">
            <div className="flex flex-wrap justify-end gap-2">
                {selection.options.map((option) => {
                    const active = selected === option.id;
                    return (
                        <button
                            key={option.id}
                            type="button"
                            disabled={disabled}
                            onClick={() => {
                                if (disabled) {
                                    return;
                                }
                                setSelected((prev) => (prev === option.id ? null : option.id));
                            }}
                            className={cn(
                                'chat-glass-surface rounded-full px-4 py-2 text-sm font-medium ring-1 transition-all',
                                'hover:bg-card/90 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50',
                                active
                                    ? 'bg-brand/10 text-brand ring-brand/30'
                                    : 'text-foreground ring-white/25 dark:ring-white/10',
                            )}
                        >
                            {option.label}
                        </button>
                    );
                })}
            </div>
            <button
                type="button"
                disabled={disabled || !canSubmit}
                onClick={handleContinue}
                className={cn(
                    'chat-glass-surface w-full rounded-full px-4 py-2.5 text-sm font-semibold text-brand ring-1 ring-brand/20',
                    'transition-all hover:bg-brand/10 active:scale-[0.99] disabled:opacity-50',
                )}
            >
                {t('onboarding.appearanceContinue')}
            </button>
        </div>
    );
}
