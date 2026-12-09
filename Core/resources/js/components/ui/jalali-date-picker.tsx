import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Calendar } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import {
    clampJalaliDay,
    combineDateAndTime,
    defaultBirthDateJalaliDraft,
    formatGregorianIsoAsJalali,
    formatPickerNumber,
    gregorianIsoToJalali,
    isGregorianIsoAllowed,
    jalaliToGregorianIso,
    jalaliDaysInMonth,
    jalaliYearRange,
    JALALI_MONTHS_EN,
    JALALI_MONTHS_FA,
    parseDateTimeValue,
    todayUtcIsoDate,
    type JalaliDateConstraint,
    type JalaliParts,
} from '@/lib/jalali-date';
import { useLocale } from '@/hooks/useLocale';
import { Button } from '@/components/ui/button';

const ITEM_HEIGHT = 44;
const VISIBLE_ROWS = 5;
const PICKER_HEIGHT = ITEM_HEIGHT * VISIBLE_ROWS;

export interface JalaliDatePickerProps {
    value: string;
    onChange: (gregorianUtcIso: string) => void;
    disabled?: boolean;
    invalid?: boolean;
    placeholder?: string;
    className?: string;
    id?: string;
    'aria-invalid'?: boolean;
    /** @default 'before-today' */
    dateConstraint?: JalaliDateConstraint;
    /** Append HH:mm to the selected date (value may be `YYYY-MM-DD` or `YYYY-MM-DDTHH:mm`). */
    includeTime?: boolean;
}

function PickerColumn({
    items,
    selected,
    onSelect,
    formatLabel,
    open,
}: {
    items: number[];
    selected: number;
    onSelect: (value: number) => void;
    formatLabel: (value: number) => string;
    open: boolean;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const scrollEndTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    const scrollToValue = useCallback(
        (value: number, behavior: ScrollBehavior = 'auto') => {
            const el = ref.current;
            if (!el) {
                return;
            }
            const index = items.indexOf(value);
            if (index < 0) {
                return;
            }
            el.scrollTo({ top: index * ITEM_HEIGHT, behavior });
        },
        [items],
    );

    useEffect(() => {
        if (open) {
            scrollToValue(selected);
        }
    }, [open, selected, scrollToValue]);

    const handleScroll = () => {
        if (scrollEndTimer.current) {
            clearTimeout(scrollEndTimer.current);
        }
        scrollEndTimer.current = setTimeout(() => {
            const el = ref.current;
            if (!el) {
                return;
            }
            const index = Math.min(
                items.length - 1,
                Math.max(0, Math.round(el.scrollTop / ITEM_HEIGHT)),
            );
            const next = items[index];
            if (next !== undefined && next !== selected) {
                onSelect(next);
            }
            scrollToValue(next ?? selected, 'smooth');
        }, 80);
    };

    return (
        <div className="relative flex-1 min-w-0">
            <div
                ref={ref}
                className="h-[220px] touch-pan-y overflow-y-auto overscroll-contain snap-y snap-mandatory [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                onScroll={handleScroll}
            >
                <div style={{ height: (VISIBLE_ROWS - 1) / 2 * ITEM_HEIGHT }} aria-hidden />
                {items.map((item) => (
                    <button
                        key={item}
                        type="button"
                        onClick={() => {
                            onSelect(item);
                            scrollToValue(item, 'smooth');
                        }}
                        className={cn(
                            'flex h-11 w-full snap-center items-center justify-center text-base transition-colors',
                            item === selected ? 'font-semibold text-brand' : 'text-muted-foreground',
                        )}
                    >
                        {formatLabel(item)}
                    </button>
                ))}
                <div style={{ height: (VISIBLE_ROWS - 1) / 2 * ITEM_HEIGHT }} aria-hidden />
            </div>
        </div>
    );
}

export function JalaliDatePicker({
    value,
    onChange,
    disabled,
    invalid,
    placeholder,
    className,
    id: idProp,
    'aria-invalid': ariaInvalid,
    dateConstraint = 'before-today',
    includeTime = false,
}: JalaliDatePickerProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const autoId = useId();
    const id = idProp ?? autoId;
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<JalaliParts>(defaultBirthDateJalaliDraft);
    const [draftTime, setDraftTime] = useState('00:00');

    const months = locale === 'fa' ? JALALI_MONTHS_FA : JALALI_MONTHS_EN;
    const allowFuture = dateConstraint === 'any';
    const { minYear, maxYear } = jalaliYearRange({ allowFuture });
    const years = Array.from({ length: maxYear - minYear + 1 }, (_, i) => maxYear - i);
    const monthNumbers = Array.from({ length: 12 }, (_, i) => i + 1);
    const daysInMonth = jalaliDaysInMonth(draft.year, draft.month);
    const days = Array.from({ length: daysInMonth }, (_, i) => i + 1);

    const defaultDraft = (): JalaliParts => {
        if (dateConstraint === 'any' || dateConstraint === 'today-or-before') {
            const today = gregorianIsoToJalali(todayUtcIsoDate());
            if (today) {
                return clampJalaliDay(today);
            }
        }
        return defaultBirthDateJalaliDraft();
    };

    const openPicker = () => {
        if (disabled) {
            return;
        }
        const parsed = parseDateTimeValue(value);
        const initial = parsed.date ? gregorianIsoToJalali(parsed.date) : null;
        setDraft(clampJalaliDay(initial ?? defaultDraft()));
        setDraftTime(parsed.time);
        setOpen(true);
    };

    const confirm = () => {
        const clamped = clampJalaliDay(draft);
        const iso = jalaliToGregorianIso(clamped);
        if (isGregorianIsoAllowed(iso, dateConstraint)) {
            onChange(includeTime ? combineDateAndTime(iso, draftTime) : iso);
            setOpen(false);
        }
    };

    useEffect(() => {
        if (!open) {
            return;
        }
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    const parsedValue = parseDateTimeValue(value);
    const displayLabel = parsedValue.date
        ? [
              formatGregorianIsoAsJalali(parsedValue.date, locale),
              includeTime && parsedValue.time ? parsedValue.time : null,
          ]
              .filter(Boolean)
              .join(' · ')
        : null;

    const sheet = open ? (
        <div className="fixed inset-0 z-[100] flex flex-col justify-end" role="dialog" aria-modal="true">
            <button
                type="button"
                className="absolute inset-0 bg-black/40 backdrop-blur-[2px]"
                aria-label={t('common.cancel')}
                onClick={() => setOpen(false)}
            />
            <div
                className={cn(
                    'relative z-10 rounded-t-2xl border-t border-border bg-card shadow-2xl',
                    'animate-in slide-in-from-bottom duration-300',
                    'safe-bottom',
                )}
            >
                <div className="flex justify-center pt-3 pb-1">
                    <div className="h-1 w-10 rounded-full bg-border" />
                </div>
                <div className="border-b border-border px-6 py-3">
                    <p className="text-center text-base font-semibold">{t('datePicker.title')}</p>
                </div>

                <div className="relative px-2">
                    <div
                        className="pointer-events-none absolute inset-x-4 top-1/2 z-10 -translate-y-1/2 rounded-xl border border-brand/20 bg-brand/5"
                        style={{ height: ITEM_HEIGHT }}
                    />
                    <div className="flex" style={{ minHeight: PICKER_HEIGHT }}>
                        <PickerColumn
                            open={open}
                            items={years}
                            selected={draft.year}
                            onSelect={(year) => setDraft((prev) => clampJalaliDay({ ...prev, year }))}
                            formatLabel={(y) => formatPickerNumber(y, locale)}
                        />
                        <PickerColumn
                            open={open}
                            items={monthNumbers}
                            selected={draft.month}
                            onSelect={(month) => setDraft((prev) => clampJalaliDay({ ...prev, month }))}
                            formatLabel={(m) => months[m - 1] ?? String(m)}
                        />
                        <PickerColumn
                            open={open}
                            items={days}
                            selected={Math.min(draft.day, daysInMonth)}
                            onSelect={(day) => setDraft((prev) => ({ ...prev, day }))}
                            formatLabel={(d) => formatPickerNumber(d, locale)}
                        />
                    </div>
                </div>

                {includeTime && (
                    <div className="border-t border-border px-6 py-3">
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">{t('datePicker.time')}</label>
                        <input
                            type="time"
                            value={draftTime}
                            onChange={(e) => setDraftTime(e.target.value)}
                            className="flex h-11 w-full rounded-xl border border-border bg-card px-3 text-sm text-foreground shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/30"
                        />
                    </div>
                )}

                <div className="flex gap-3 border-t border-border p-4">
                    <Button variant="outline" className="flex-1" type="button" onClick={() => setOpen(false)}>
                        {t('common.cancel')}
                    </Button>
                    <Button
                        className="flex-1"
                        type="button"
                        onClick={confirm}
                        disabled={
                            !isGregorianIsoAllowed(jalaliToGregorianIso(clampJalaliDay(draft)), dateConstraint)
                        }
                    >
                        {t('common.confirm')}
                    </Button>
                </div>
            </div>
        </div>
    ) : null;

    return (
        <>
            <button
                id={id}
                type="button"
                disabled={disabled}
                aria-invalid={ariaInvalid ?? invalid}
                onClick={openPicker}
                className={cn(
                    'flex h-11 w-full items-center justify-between gap-2 rounded-xl border border-border bg-card px-3 py-2 text-sm text-foreground shadow-sm transition-colors',
                    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/30',
                    'disabled:cursor-not-allowed disabled:opacity-50',
                    'active:scale-[0.99]',
                    !displayLabel && 'text-muted-foreground',
                    invalid && 'border-red-500 focus-visible:ring-red-500/30',
                    className,
                )}
            >
                <span className="truncate text-start">
                    {displayLabel ?? placeholder ?? t('datePicker.placeholder')}
                </span>
                <Calendar className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden />
            </button>
            {typeof document !== 'undefined' && sheet ? createPortal(sheet, document.body) : null}
        </>
    );
}
