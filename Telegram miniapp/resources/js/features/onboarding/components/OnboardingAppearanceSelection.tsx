import { useEffect, useRef, useState, type MouseEvent, type PointerEvent } from 'react';
import type { AiOnboardingAppearanceSelection } from '@/platform/api/types';
import { isAppearanceSelectionValid } from '../helpers';

export function OnboardingAppearanceSelection({
    selection,
    disabled,
    onSubmit,
}: {
    selection: AiOnboardingAppearanceSelection;
    disabled: boolean;
    onSubmit: (ownTagIds: number[]) => void;
}) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const lockedRef = useRef(false);

    const groupKey = `${selection.group_slug}:${selection.options.map((o) => o.own_tag_id).join(',')}`;

    useEffect(() => {
        setSelectedIds([]);
        lockedRef.current = false;
    }, [groupKey]);

    useEffect(() => {
        if (!disabled) {
            lockedRef.current = false;
        }
    }, [disabled]);

    const isMulti = selection.selection_mode === 'multi';
    const max = Math.max(1, Number(selection.max_selections) || 1);
    const canSend = isAppearanceSelectionValid(selection, selectedIds);

    const toggle = (ownTagId: number) => {
        if (disabled || lockedRef.current) {
            return;
        }

        setSelectedIds((prev) => {
            if (prev.includes(ownTagId)) {
                return prev.filter((id) => id !== ownTagId);
            }

            if (!isMulti) {
                return [ownTagId];
            }

            if (prev.length >= max) {
                return prev;
            }

            return [...prev, ownTagId];
        });
    };

    const submit = () => {
        if (disabled || !canSend || lockedRef.current) {
            return;
        }
        lockedRef.current = true;
        onSubmit([...selectedIds]);
    };

    const keepFocused = (e: MouseEvent | PointerEvent) => {
        e.preventDefault();
    };

    return (
        <div className="ai-ob-brutal-appearance" role="group" aria-label="گزینه‌های ظاهر">
            <div className="ai-ob-brutal-appearance__chips">
                {selection.options.map((option) => {
                    const selected = selectedIds.includes(option.own_tag_id);
                    const atCap = isMulti && !selected && selectedIds.length >= max;
                    return (
                        <button
                            key={option.own_tag_id}
                            type="button"
                            className={`ai-ob-brutal-appearance__chip${selected ? ' ai-ob-brutal-appearance__chip--on' : ''}${atCap ? ' ai-ob-brutal-appearance__chip--disabled' : ''}`}
                            disabled={disabled || atCap}
                            aria-pressed={selected}
                            onClick={() => toggle(option.own_tag_id)}
                        >
                            {option.label}
                        </button>
                    );
                })}
            </div>

            <button
                type="button"
                className="ai-ob-brutal-save"
                disabled={disabled || !canSend}
                onMouseDown={keepFocused}
                onPointerDown={keepFocused}
                onClick={submit}
            >
                ادامه
            </button>
        </div>
    );
}
