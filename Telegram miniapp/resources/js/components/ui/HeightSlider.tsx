import { useCallback, useEffect, useRef } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';

interface HeightSliderProps {
    min: number;
    max: number;
    value: number;
    onChange: (value: number) => void;
    disabled?: boolean;
    className?: string;
    'aria-label'?: string;
}

const THUMB_SIZE = 26;

function clamp(value: number, lower: number, upper: number): number {
    return Math.min(Math.max(value, lower), upper);
}

export function HeightSlider({
    min,
    max,
    value,
    onChange,
    disabled = false,
    className = '',
    'aria-label': ariaLabel = 'قد',
}: HeightSliderProps) {
    const trackRef = useRef<HTMLDivElement>(null);
    const draggingRef = useRef(false);

    const toPercent = useCallback((next: number) => {
        if (max <= min) {
            return 0;
        }
        return ((next - min) / (max - min)) * 100;
    }, [min, max]);

    const valueFromClientX = useCallback((clientX: number) => {
        const track = trackRef.current;
        if (!track) {
            return min;
        }

        const rect = track.getBoundingClientRect();
        if (rect.width <= 0) {
            return min;
        }

        // RTL track: right edge = min, left edge = max
        const fraction = clamp((rect.right - clientX) / rect.width, 0, 1);
        return Math.round(min + fraction * (max - min));
    }, [min, max]);

    useEffect(() => {
        const onPointerMove = (event: PointerEvent) => {
            if (!draggingRef.current || disabled) {
                return;
            }
            onChange(valueFromClientX(event.clientX));
        };

        const onPointerUp = () => {
            draggingRef.current = false;
        };

        window.addEventListener('pointermove', onPointerMove);
        window.addEventListener('pointerup', onPointerUp);
        window.addEventListener('pointercancel', onPointerUp);

        return () => {
            window.removeEventListener('pointermove', onPointerMove);
            window.removeEventListener('pointerup', onPointerUp);
            window.removeEventListener('pointercancel', onPointerUp);
        };
    }, [disabled, onChange, valueFromClientX]);

    const startDrag = useCallback((event: ReactPointerEvent<HTMLButtonElement>) => {
        if (disabled) {
            return;
        }
        event.preventDefault();
        draggingRef.current = true;
        event.currentTarget.setPointerCapture(event.pointerId);
        onChange(valueFromClientX(event.clientX));
    }, [disabled, onChange, valueFromClientX]);

    const onTrackPointerDown = useCallback((event: ReactPointerEvent<HTMLDivElement>) => {
        if (disabled || event.button !== 0) {
            return;
        }
        event.preventDefault();
        draggingRef.current = true;
        onChange(valueFromClientX(event.clientX));
    }, [disabled, onChange, valueFromClientX]);

    const percent = toPercent(value);

    return (
        <div className={`ep-height-slider ${className}`.trim()}>
            <div
                className="ep-height-slider__track"
                ref={trackRef}
                onPointerDown={onTrackPointerDown}
            >
                <div
                    className="ep-height-slider__fill"
                    style={{ width: `${percent}%` }}
                />
                <button
                    type="button"
                    className="ep-height-slider__thumb"
                    style={{ right: `calc(${percent}% - ${THUMB_SIZE / 2}px)` }}
                    aria-label={ariaLabel}
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={value}
                    role="slider"
                    disabled={disabled}
                    onPointerDown={startDrag}
                />
            </div>
        </div>
    );
}
