import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
    JALALI_MONTH_NAMES,
    clampJalaliDay,
    daysInJalaliMonth,
    jalaliBirthYearRange,
    toPersianDigits,
    type JalaliBirthParts,
} from '@/features/onboarding/helpers';
import type { TelegramWebApp } from '@/platform/telegram/types';

const ITEM_HEIGHT = 40;

export interface JalaliBirthdayWheelProps {
    value: JalaliBirthParts;
    onChange: (next: JalaliBirthParts) => void;
    disabled?: boolean;
    /** Show only the selected row; non-selected options fade out. */
    collapsed?: boolean;
    webApp?: TelegramWebApp | null;
    className?: string;
}

type ColumnKind = 'year' | 'month' | 'day';

interface WheelColumnProps {
    kind: ColumnKind;
    ariaLabel: string;
    values: number[];
    selected: number;
    disabled?: boolean;
    collapsed?: boolean;
    formatLabel: (value: number) => string;
    onSelect: (value: number) => void;
    onHaptic?: () => void;
}

function nearestIndexFromScroll(scrollTop: number, length: number): number {
    if (length <= 0) {
        return 0;
    }
    return Math.min(Math.max(0, Math.round(scrollTop / ITEM_HEIGHT)), length - 1);
}

function WheelColumn({
    kind,
    ariaLabel,
    values,
    selected,
    disabled,
    collapsed,
    formatLabel,
    onSelect,
    onHaptic,
}: WheelColumnProps) {
    const listRef = useRef<HTMLDivElement>(null);
    const valuesRef = useRef(values);
    const settleTimerRef = useRef<number | null>(null);
    const syncingRef = useRef(false);
    const lastEmittedRef = useRef(selected);
    const [active, setActive] = useState(selected);

    valuesRef.current = values;

    const scrollToIndex = useCallback((index: number, behavior: ScrollBehavior = 'auto') => {
        const el = listRef.current;
        if (!el || index < 0) {
            return;
        }
        syncingRef.current = true;
        el.scrollTo({ top: index * ITEM_HEIGHT, behavior });
        window.setTimeout(() => {
            syncingRef.current = false;
        }, behavior === 'smooth' ? 280 : 50);
    }, []);

    useEffect(() => {
        const index = values.indexOf(selected);
        if (index < 0) {
            return;
        }
        lastEmittedRef.current = selected;
        setActive(selected);

        const el = listRef.current;
        if (!el) {
            return;
        }
        const nearest = values[nearestIndexFromScroll(el.scrollTop, values.length)];
        if (nearest === selected) {
            return;
        }
        scrollToIndex(index, 'auto');
    }, [selected, values, scrollToIndex]);

    // Spacer height changes with collapsed — force re-center the selected row.
    useEffect(() => {
        const index = values.indexOf(selected);
        if (index < 0) {
            return;
        }
        const id = window.requestAnimationFrame(() => {
            scrollToIndex(index, 'auto');
        });
        return () => window.cancelAnimationFrame(id);
    }, [collapsed, selected, values, scrollToIndex]);

    useEffect(() => {
        return () => {
            if (settleTimerRef.current !== null) {
                window.clearTimeout(settleTimerRef.current);
            }
        };
    }, []);

    function emitIfChanged(next: number) {
        if (next === lastEmittedRef.current) {
            return;
        }
        lastEmittedRef.current = next;
        onHaptic?.();
        onSelect(next);
    }

    function handleScroll() {
        if (disabled || collapsed || syncingRef.current) {
            return;
        }
        const el = listRef.current;
        if (!el) {
            return;
        }

        const index = nearestIndexFromScroll(el.scrollTop, valuesRef.current.length);
        const live = valuesRef.current[index];
        if (live !== undefined) {
            setActive((prev) => (prev === live ? prev : live));
        }

        if (settleTimerRef.current !== null) {
            window.clearTimeout(settleTimerRef.current);
        }
        settleTimerRef.current = window.setTimeout(() => {
            const settledIndex = nearestIndexFromScroll(el.scrollTop, valuesRef.current.length);
            const settled = valuesRef.current[settledIndex];
            if (settled === undefined) {
                return;
            }
            setActive(settled);
            emitIfChanged(settled);
            scrollToIndex(settledIndex, 'smooth');
        }, 90);
    }

    return (
        <div
            ref={listRef}
            className={`ai-ob-birth-wheel__col${kind === 'month' ? ' ai-ob-birth-wheel__col--month' : ''}`}
            role="listbox"
            aria-label={ariaLabel}
            aria-disabled={disabled || collapsed || undefined}
            tabIndex={disabled || collapsed ? -1 : 0}
            onScroll={handleScroll}
        >
            <div className="ai-ob-birth-wheel__spacer" aria-hidden="true" />
            {values.map((value) => {
                const isActive = value === active;
                return (
                    <div
                        key={`${kind}-${value}`}
                        role="option"
                        aria-selected={isActive}
                        className={[
                            'ai-ob-birth-wheel__item',
                            kind === 'month' ? 'ai-ob-birth-wheel__item--month' : '',
                            isActive ? 'ai-ob-birth-wheel__item--active' : '',
                        ].filter(Boolean).join(' ')}
                        onClick={() => {
                            if (disabled || collapsed) {
                                return;
                            }
                            const index = values.indexOf(value);
                            setActive(value);
                            emitIfChanged(value);
                            scrollToIndex(index, 'smooth');
                        }}
                    >
                        {formatLabel(value)}
                    </div>
                );
            })}
            <div className="ai-ob-birth-wheel__spacer" aria-hidden="true" />
        </div>
    );
}

export function JalaliBirthdayWheel({
    value,
    onChange,
    disabled = false,
    collapsed = false,
    webApp = null,
    className = '',
}: JalaliBirthdayWheelProps) {
    const { minYear, maxYear } = useMemo(() => jalaliBirthYearRange(), []);

    const years = useMemo(() => {
        const list: number[] = [];
        for (let y = maxYear; y >= minYear; y -= 1) {
            list.push(y);
        }
        return list;
    }, [minYear, maxYear]);

    const months = useMemo(() => Array.from({ length: 12 }, (_, i) => i + 1), []);

    const days = useMemo(() => {
        const count = daysInJalaliMonth(value.year, value.month);
        return Array.from({ length: count }, (_, i) => i + 1);
    }, [value.year, value.month]);

    const fireHaptic = useCallback(() => {
        try {
            webApp?.HapticFeedback?.selectionChanged();
        } catch {
            // Telegram haptic is best-effort.
        }
    }, [webApp]);

    function update(partial: Partial<JalaliBirthParts>) {
        const year = partial.year ?? value.year;
        const month = partial.month ?? value.month;
        const rawDay = partial.day ?? value.day;
        const day = clampJalaliDay(year, month, rawDay);
        if (year === value.year && month === value.month && day === value.day) {
            return;
        }
        onChange({ year, month, day });
    }

    const rootClass = [
        'ai-ob-birth-wheel',
        collapsed ? 'ai-ob-birth-wheel--collapsed' : '',
        className,
    ].filter(Boolean).join(' ');

    return (
        <div className={rootClass} aria-disabled={disabled || undefined}>
            <div className="ai-ob-birth-wheel__highlight" aria-hidden="true" />
            <div className="ai-ob-birth-wheel__fade ai-ob-birth-wheel__fade--top" aria-hidden="true" />
            <div className="ai-ob-birth-wheel__fade ai-ob-birth-wheel__fade--bottom" aria-hidden="true" />
            <div className="ai-ob-birth-wheel__cols">
                {/* DOM: year → month → day; RTL flex places year on the right */}
                <WheelColumn
                    kind="year"
                    ariaLabel="سال تولد"
                    values={years}
                    selected={value.year}
                    disabled={disabled}
                    collapsed={collapsed}
                    formatLabel={(y) => toPersianDigits(y)}
                    onSelect={(year) => update({ year })}
                    onHaptic={fireHaptic}
                />
                <WheelColumn
                    kind="month"
                    ariaLabel="ماه تولد"
                    values={months}
                    selected={value.month}
                    disabled={disabled}
                    collapsed={collapsed}
                    formatLabel={(m) => JALALI_MONTH_NAMES[m - 1] ?? toPersianDigits(m)}
                    onSelect={(month) => update({ month })}
                    onHaptic={fireHaptic}
                />
                <WheelColumn
                    kind="day"
                    ariaLabel="روز تولد"
                    values={days}
                    selected={value.day}
                    disabled={disabled}
                    collapsed={collapsed}
                    formatLabel={(d) => toPersianDigits(d)}
                    onSelect={(day) => update({ day })}
                    onHaptic={fireHaptic}
                />
            </div>
        </div>
    );
}
