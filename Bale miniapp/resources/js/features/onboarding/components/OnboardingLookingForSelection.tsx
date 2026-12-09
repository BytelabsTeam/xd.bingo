import { useEffect, useRef, useState, type MouseEvent, type PointerEvent } from 'react';
import type { AiOnboardingLookingForOptions } from '@/platform/api/types';
import { isLookingForSelectionValid } from '../helpers';

export function OnboardingLookingForSelection({
    options,
    disabled,
    onSubmit,
}: {
    options: AiOnboardingLookingForOptions;
    disabled: boolean;
    onSubmit: (lookingFor: string) => void;
}) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const lockedRef = useRef(false);

    const optionsKey = options.options.map((o) => o.id).join(',');

    useEffect(() => {
        setSelectedId(null);
        lockedRef.current = false;
    }, [optionsKey]);

    useEffect(() => {
        if (!disabled) {
            lockedRef.current = false;
        }
    }, [disabled]);

    const canSend = isLookingForSelectionValid(options, selectedId);

    const select = (id: string) => {
        if (disabled || lockedRef.current) {
            return;
        }
        setSelectedId(id);
    };

    const submit = () => {
        if (disabled || !selectedId || !canSend || lockedRef.current) {
            return;
        }
        lockedRef.current = true;
        onSubmit(selectedId);
    };

    const keepFocused = (e: MouseEvent | PointerEvent) => {
        e.preventDefault();
    };

    return (
        <div className="ai-ob-brutal-appearance" role="group" aria-label="دنبال چی می‌گردی">
            <div className="ai-ob-brutal-appearance__chips">
                {options.options.map((option) => {
                    const selected = selectedId === option.id;
                    return (
                        <button
                            key={option.id}
                            type="button"
                            className={`ai-ob-brutal-appearance__chip${selected ? ' ai-ob-brutal-appearance__chip--on' : ''}`}
                            disabled={disabled}
                            aria-pressed={selected}
                            onClick={() => select(option.id)}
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
