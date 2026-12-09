import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { AiOnboardingAppearanceSelection } from '@/types/api';
import { cn } from '@/lib/utils';

interface OnboardingAppearanceChipsProps {
    selection: AiOnboardingAppearanceSelection;
    disabled?: boolean;
    onSubmit: (ownTagIds: number[]) => void;
}

export function OnboardingAppearanceChips({
    selection,
    disabled = false,
    onSubmit,
}: OnboardingAppearanceChipsProps) {
    const { t } = useTranslation();
    const isMulti = selection.selection_mode === 'multi' || selection.max_selections > 1;
    const [selected, setSelected] = useState<number[]>([]);

    const canSubmit = useMemo(() => {
        const count = selected.length;
        return count >= selection.min_selections && count <= selection.max_selections;
    }, [selected.length, selection.max_selections, selection.min_selections]);

    const toggle = (id: number) => {
        if (disabled) {
            return;
        }

        setSelected((prev) => {
            if (!isMulti) {
                return prev.includes(id) ? [] : [id];
            }

            if (prev.includes(id)) {
                return prev.filter((item) => item !== id);
            }

            if (prev.length >= selection.max_selections) {
                return prev;
            }

            return [...prev, id];
        });
    };

    const handleContinue = () => {
        if (!canSubmit || disabled) {
            return;
        }
        onSubmit(selected);
        setSelected([]);
    };

    if (selection.options.length === 0) {
        return null;
    }

    return (
        <div className="z-10 shrink-0 space-y-2 px-3 pb-2">
            <div className="flex flex-wrap justify-end gap-2">
                {selection.options.map((option) => {
                    const active = selected.includes(option.own_tag_id);
                    return (
                        <button
                            key={option.own_tag_id}
                            type="button"
                            disabled={disabled}
                            onClick={() => toggle(option.own_tag_id)}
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
