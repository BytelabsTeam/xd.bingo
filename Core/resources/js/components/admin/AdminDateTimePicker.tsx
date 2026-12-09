import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { CalendarDays, ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/hooks/useLocale';
import {
    clampJalaliDay,
    combineDateAndTime,
    formatGregorianIsoAsJalali,
    formatPickerNumber,
    gregorianIsoToJalali,
    jalaliDaysInMonth,
    jalaliToGregorianIso,
    parseDateTimeValue,
    JALALI_MONTHS_EN,
    JALALI_MONTHS_FA,
    type JalaliParts,
} from '@/lib/jalali-date';
import { cn } from '@/lib/utils';

/** Attribute used so parent Dialogs can ignore interact-outside for this popover. */
export const ADMIN_DATETIME_PICKER_ATTR = 'data-admin-datetime-picker';

const PANEL_WIDTH = 320;
const PANEL_GAP = 8;

export interface AdminDateTimePickerProps {
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    placeholder?: string;
    className?: string;
}

function todayJalali(): JalaliParts {
    const now = new Date();
    const iso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    return gregorianIsoToJalali(iso) ?? { year: 1404, month: 1, day: 1 };
}

function nowTime(): string {
    const now = new Date();
    return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
}

function clamp(n: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, n));
}

export function AdminDateTimePicker({
    value,
    onChange,
    disabled,
    placeholder,
    className,
}: AdminDateTimePickerProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const triggerRef = useRef<HTMLButtonElement>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [coords, setCoords] = useState<{ top: number; left: number } | null>(null);

    const parsed = parseDateTimeValue(value);
    const selectedJalali = parsed.date ? gregorianIsoToJalali(parsed.date) : null;

    const [view, setView] = useState<JalaliParts>(() => selectedJalali ?? todayJalali());
    const [time, setTime] = useState(parsed.time || nowTime());

    useEffect(() => {
        if (!open) return;
        const next = selectedJalali ?? todayJalali();
        setView(next);
        setTime(parsed.time && parsed.time !== '00:00' ? parsed.time : value ? parsed.time : nowTime());
    }, [open]); // eslint-disable-line react-hooks/exhaustive-deps

    const updatePosition = () => {
        const trigger = triggerRef.current;
        const panel = panelRef.current;
        if (!trigger) return;

        const rect = trigger.getBoundingClientRect();
        const panelHeight = panel?.offsetHeight ?? 360;
        const spaceBelow = window.innerHeight - rect.bottom - PANEL_GAP;
        const placeAbove = spaceBelow < panelHeight && rect.top > spaceBelow;

        const top = placeAbove
            ? rect.top - panelHeight - PANEL_GAP
            : rect.bottom + PANEL_GAP;

        const preferredLeft =
            locale === 'fa' ? rect.right - PANEL_WIDTH : rect.left;

        setCoords({
            top: clamp(top, PANEL_GAP, window.innerHeight - panelHeight - PANEL_GAP),
            left: clamp(preferredLeft, PANEL_GAP, window.innerWidth - PANEL_WIDTH - PANEL_GAP),
        });
    };

    useLayoutEffect(() => {
        if (!open) {
            setCoords(null);
            return;
        }
        updatePosition();
        const onReposition = () => updatePosition();
        window.addEventListener('resize', onReposition);
        window.addEventListener('scroll', onReposition, true);
        return () => {
            window.removeEventListener('resize', onReposition);
            window.removeEventListener('scroll', onReposition, true);
        };
    }, [open, locale, view.year, view.month]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (!open) return;

        const onPointerDown = (event: PointerEvent) => {
            const target = event.target as Node | null;
            if (!target) return;
            if (triggerRef.current?.contains(target)) return;
            if (panelRef.current?.contains(target)) return;
            setOpen(false);
        };

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.stopPropagation();
                setOpen(false);
            }
        };

        document.addEventListener('pointerdown', onPointerDown, true);
        document.addEventListener('keydown', onKeyDown, true);
        return () => {
            document.removeEventListener('pointerdown', onPointerDown, true);
            document.removeEventListener('keydown', onKeyDown, true);
        };
    }, [open]);

    const months = locale === 'fa' ? JALALI_MONTHS_FA : JALALI_MONTHS_EN;
    const daysInMonth = jalaliDaysInMonth(view.year, view.month);

    const weekdayLabels = useMemo(
        () =>
            locale === 'fa'
                ? ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']
                : ['Sa', 'Su', 'Mo', 'Tu', 'We', 'Th', 'Fr'],
        [locale],
    );

    const leadingBlanks = useMemo(() => {
        const gIso = jalaliToGregorianIso({ year: view.year, month: view.month, day: 1 });
        const [y, m, d] = gIso.split('-').map(Number);
        const jsDay = new Date(Date.UTC(y, m - 1, d)).getUTCDay();
        return (jsDay + 1) % 7;
    }, [view.year, view.month]);

    const displayLabel = value
        ? (() => {
              const { date, time: tm } = parseDateTimeValue(value);
              const jalali = formatGregorianIsoAsJalali(date, locale) ?? date;
              return `${jalali} · ${tm}`;
          })()
        : null;

    const selectDay = (day: number) => {
        const parts = clampJalaliDay({ year: view.year, month: view.month, day });
        const dateIso = jalaliToGregorianIso(parts);
        onChange(combineDateAndTime(dateIso, time));
    };

    const applyTime = (nextTime: string) => {
        setTime(nextTime);
        if (!parsed.date && !selectedJalali) {
            const parts = clampJalaliDay(view);
            const dateIso = jalaliToGregorianIso(parts);
            onChange(combineDateAndTime(dateIso, nextTime));
            return;
        }
        const dateIso = parsed.date || jalaliToGregorianIso(selectedJalali ?? view);
        onChange(combineDateAndTime(dateIso, nextTime));
    };

    const shiftMonth = (delta: number) => {
        let month = view.month + delta;
        let year = view.year;
        if (month < 1) {
            month = 12;
            year -= 1;
        } else if (month > 12) {
            month = 1;
            year += 1;
        }
        setView(clampJalaliDay({ year, month, day: Math.min(view.day, jalaliDaysInMonth(year, month)) }));
    };

    const panel =
        open && typeof document !== 'undefined'
            ? createPortal(
                  <div
                      ref={panelRef}
                      data-admin-datetime-picker=""
                      dir={locale === 'fa' ? 'rtl' : 'ltr'}
                      className="fixed z-[200] w-80 rounded-xl border border-border bg-card p-3 shadow-xl"
                      style={{
                          top: coords?.top ?? -9999,
                          left: coords?.left ?? -9999,
                          visibility: coords ? 'visible' : 'hidden',
                      }}
                      onPointerDown={(e) => e.stopPropagation()}
                  >
                      <div className="mb-3 flex items-center justify-between gap-2">
                          <Button type="button" variant="ghost" size="sm" onClick={() => shiftMonth(-1)}>
                              <ChevronLeft className="h-4 w-4" />
                          </Button>
                          <p className="text-sm font-medium">
                              {months[view.month - 1]} {formatPickerNumber(view.year, locale)}
                          </p>
                          <Button type="button" variant="ghost" size="sm" onClick={() => shiftMonth(1)}>
                              <ChevronRight className="h-4 w-4" />
                          </Button>
                      </div>

                      <div className="mb-1 grid grid-cols-7 gap-1 text-center text-[11px] text-muted-foreground">
                          {weekdayLabels.map((label) => (
                              <span key={label}>{label}</span>
                          ))}
                      </div>
                      <div className="grid grid-cols-7 gap-1">
                          {Array.from({ length: leadingBlanks }).map((_, i) => (
                              <span key={`blank-${i}`} />
                          ))}
                          {Array.from({ length: daysInMonth }, (_, i) => i + 1).map((day) => {
                              const isSelected =
                                  selectedJalali?.year === view.year &&
                                  selectedJalali?.month === view.month &&
                                  selectedJalali?.day === day;
                              return (
                                  <button
                                      key={day}
                                      type="button"
                                      onClick={() => selectDay(day)}
                                      className={cn(
                                          'h-8 rounded-lg text-sm transition-colors',
                                          isSelected ? 'bg-brand text-white' : 'hover:bg-muted',
                                      )}
                                  >
                                      {formatPickerNumber(day, locale)}
                                  </button>
                              );
                          })}
                      </div>

                      <div className="mt-3 flex items-center gap-2">
                          <label className="shrink-0 text-xs text-muted-foreground">
                              {t('admin.broadcasts.timeLabel')}
                          </label>
                          <Input
                              type="time"
                              value={time}
                              onChange={(e) => applyTime(e.target.value || '00:00')}
                              className="h-9"
                          />
                      </div>

                      <div className="mt-3 flex justify-end gap-2">
                          <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)}>
                              {t('common.close')}
                          </Button>
                      </div>
                  </div>,
                  document.body,
              )
            : null;

    return (
        <div className={cn(className)}>
            <button
                ref={triggerRef}
                type="button"
                disabled={disabled}
                onClick={() => setOpen((o) => !o)}
                className={cn(
                    'flex h-10 w-full items-center gap-2 rounded-xl border border-border bg-card px-3 text-sm',
                    'outline-none focus:border-brand focus:ring-2 focus:ring-brand/20',
                    !displayLabel && 'text-muted-foreground',
                    disabled && 'opacity-50',
                )}
            >
                <CalendarDays className="h-4 w-4 shrink-0 text-muted-foreground" />
                <span className="flex-1 truncate text-start">
                    {displayLabel ?? placeholder ?? t('admin.broadcasts.scheduledPlaceholder')}
                </span>
                {value && !disabled && (
                    <span
                        role="button"
                        tabIndex={0}
                        className="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        onClick={(e) => {
                            e.stopPropagation();
                            onChange('');
                            setOpen(false);
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.preventDefault();
                                e.stopPropagation();
                                onChange('');
                                setOpen(false);
                            }
                        }}
                    >
                        <X className="h-3.5 w-3.5" />
                    </span>
                )}
            </button>
            {panel}
        </div>
    );
}
