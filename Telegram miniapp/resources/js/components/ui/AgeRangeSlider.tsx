import { useCallback, useEffect, useRef } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';

interface AgeRangeSliderProps {
    min: number;
    max: number;
    valueMin: number;
    valueMax: number;
    onMinChange: (value: number) => void;
    onMaxChange: (value: number) => void;
    className?: string;
}

const THUMB_SIZE = 22;

function clamp(value: number, lower: number, upper: number): number {
    return Math.min(Math.max(value, lower), upper);
}

export function AgeRangeSlider({
    min,
    max,
    valueMin,
    valueMax,
    onMinChange,
    onMaxChange,
    className = '',
}: AgeRangeSliderProps) {
    const trackRef = useRef<HTMLDivElement>(null);
    const draggingRef = useRef<'min' | 'max' | null>(null);

    const toPercent = useCallback((value: number) => {
        return ((value - min) / (max - min)) * 100;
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

        const fraction = clamp((rect.right - clientX) / rect.width, 0, 1);
        return Math.round(min + fraction * (max - min));
    }, [min, max]);

    useEffect(() => {
        const onPointerMove = (event: PointerEvent) => {
            const thumb = draggingRef.current;
            if (!thumb) {
                return;
            }

            const next = valueFromClientX(event.clientX);
            if (thumb === 'min') {
                onMinChange(Math.min(next, valueMax));
                return;
            }
            onMaxChange(Math.max(next, valueMin));
        };

        const onPointerUp = () => {
            draggingRef.current = null;
        };

        window.addEventListener('pointermove', onPointerMove);
        window.addEventListener('pointerup', onPointerUp);
        window.addEventListener('pointercancel', onPointerUp);

        return () => {
            window.removeEventListener('pointermove', onPointerMove);
            window.removeEventListener('pointerup', onPointerUp);
            window.removeEventListener('pointercancel', onPointerUp);
        };
    }, [onMaxChange, onMinChange, valueFromClientX, valueMax, valueMin]);

    const startDrag = useCallback((thumb: 'min' | 'max') => (event: ReactPointerEvent<HTMLButtonElement>) => {
        event.preventDefault();
        draggingRef.current = thumb;
        event.currentTarget.setPointerCapture(event.pointerId);
    }, []);

    const minPercent = toPercent(valueMin);
    const maxPercent = toPercent(valueMax);
    const minThumbZ = valueMin > valueMax - 8 ? 4 : 2;
    const maxThumbZ = valueMin > valueMax - 8 ? 2 : 4;

    return (
        <div className={`search-age-slider ${className}`.trim()}>
            <div className="search-age-slider__track" ref={trackRef}>
                <div
                    className="search-age-slider__fill"
                    style={{
                        right: `${minPercent}%`,
                        width: `${Math.max(maxPercent - minPercent, 0)}%`,
                    }}
                />
                <button
                    type="button"
                    className="search-age-slider__thumb search-age-slider__thumb--min"
                    style={{
                        right: `calc(${minPercent}% - ${THUMB_SIZE / 2}px)`,
                        zIndex: minThumbZ,
                    }}
                    aria-label="حداقل سن"
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={valueMin}
                    onPointerDown={startDrag('min')}
                />
                <button
                    type="button"
                    className="search-age-slider__thumb search-age-slider__thumb--max"
                    style={{
                        right: `calc(${maxPercent}% - ${THUMB_SIZE / 2}px)`,
                        zIndex: maxThumbZ,
                    }}
                    aria-label="حداکثر سن"
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={valueMax}
                    onPointerDown={startDrag('max')}
                />
            </div>
        </div>
    );
}
