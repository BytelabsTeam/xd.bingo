import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import {
    IconBriefcase,
    IconCheck,
    IconChevronLeft,
    IconClose,
    IconExercise,
    IconGraduationCap,
    IconHeight,
    IconSearch,
    IconSmoking,
    IconWineGlass,
} from '@/components/ui/AppIcon';
import { HeightSlider } from '@/components/ui/HeightSlider';
import type { ProfileMoreInfoOptions } from '@/platform/api/types';
import {
    LOOKING_FOR_OPTIONS,
    lookingForLabel,
} from '@/platform/lib/lookingFor';
import { MORE_INFO_OPTIONS_FALLBACK } from '@/platform/lib/moreInfoOptions';
import {
    fetchMoreInfoOptions,
    refreshEditFieldError,
    saveHeightImmediate,
    saveLookingForImmediate,
    saveMoreInfoEnumField,
    saveMoreInfoTextField,
    type MoreInfoEnumField,
    type MoreInfoTextField,
} from '../controllers/editProfileController';
import { useStrangerStore } from '../state/strangerStore';

const UNSET_LABEL = 'تعیین نشده';
const CLEAR_LABEL = 'ترجیح می‌دم نگم';

type EnumPickerKind = MoreInfoEnumField | 'looking_for';
type TextPickerKind = MoreInfoTextField;
type RowKey = MoreInfoEnumField | MoreInfoTextField | 'height' | 'looking_for';

type ActivePicker =
    | { mode: 'enum'; kind: EnumPickerKind }
    | { mode: 'text'; kind: TextPickerKind }
    | { mode: 'height' }
    | null;

/** UI slider range for height picker (cm). Core still accepts 100–250. */
const HEIGHT_SLIDER = { min: 140, max: 220, default: 170 } as const;

const ENUM_LABELS: Record<MoreInfoEnumField, string> = {
    education: 'تحصیلات',
    exercise: 'ورزش',
    drinking: 'نوشیدنی',
    smoking: 'سیگار',
};

const TEXT_LABELS: Record<MoreInfoTextField, string> = {
    job: 'شغل',
    field_of_study: 'رشته تحصیلی',
};

const ROW_ICONS: Record<RowKey, ReactNode> = {
    height: <IconHeight width={20} height={20} />,
    job: <IconBriefcase width={20} height={20} />,
    education: <IconGraduationCap width={20} height={20} />,
    field_of_study: <IconGraduationCap width={20} height={20} />,
    exercise: <IconExercise width={20} height={20} />,
    drinking: <IconWineGlass width={20} height={20} />,
    smoking: <IconSmoking width={20} height={20} />,
    looking_for: <IconSearch width={20} height={20} />,
};

function toFaDigits(value: string | number): string {
    return String(value).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)] ?? digit);
}

const EMPTY_MORE_INFO = {
    job: null as string | null,
    education: null as string | null,
    field_of_study: null as string | null,
    exercise: null as string | null,
    drinking: null as string | null,
    smoking: null as string | null,
};

function resolveEnumLabel(
    field: MoreInfoEnumField,
    value: string | null | undefined,
    options: ProfileMoreInfoOptions,
): string | null {
    if (!value) {
        return null;
    }
    const catalog = options[field]?.options ?? [];
    return catalog.find((opt) => opt.id === value)?.label ?? value;
}

export function MoreInfoSection() {
    const editForm = useStrangerStore((s) => s.editForm);
    const moreInfo = useStrangerStore((s) => s.cachedProfile?.more_info) ?? EMPTY_MORE_INFO;
    const showToast = useStrangerStore((s) => s.showToast);
    const editFieldErrors = useStrangerStore((s) => s.editFieldErrors);

    const [options, setOptions] = useState<ProfileMoreInfoOptions>(MORE_INFO_OPTIONS_FALLBACK);
    const [active, setActive] = useState<ActivePicker>(null);
    const [saving, setSaving] = useState(false);
    const [textDraft, setTextDraft] = useState('');
    const [textError, setTextError] = useState<string | null>(null);
    const [heightDraft, setHeightDraft] = useState(HEIGHT_SLIDER.default);

    useEffect(() => {
        let cancelled = false;
        void fetchMoreInfoOptions()
            .then((data) => {
                if (!cancelled) {
                    setOptions(data);
                }
            });
        return () => {
            cancelled = true;
        };
    }, []);

    const clampHeightSlider = useCallback((raw: number) => {
        return Math.min(HEIGHT_SLIDER.max, Math.max(HEIGHT_SLIDER.min, Math.round(raw)));
    }, []);

    const openHeightPicker = useCallback(() => {
        const parsed = Number.parseInt(editForm.height.trim(), 10);
        const initial = Number.isFinite(parsed) && parsed > 0
            ? clampHeightSlider(parsed)
            : HEIGHT_SLIDER.default;
        setHeightDraft(initial);
        setTextError(null);
        setActive({ mode: 'height' });
    }, [clampHeightSlider, editForm.height]);

    const heightDisplay = editForm.height.trim()
        ? `${toFaDigits(editForm.height)} cm`
        : null;
    const lookingForDisplay = lookingForLabel(editForm.looking_for);

    const rows = useMemo(() => {
        const jobMax = options.text_fields.job.max_length ?? 20;
        const studyMax = options.text_fields.field_of_study.max_length ?? 20;

        return [
            {
                key: 'height' as const,
                label: 'قد',
                value: heightDisplay,
                invalid: Boolean(editFieldErrors.edit_height),
                onOpen: openHeightPicker,
            },
            {
                key: 'job' as const,
                label: TEXT_LABELS.job,
                value: moreInfo.job,
                invalid: false,
                onOpen: () => {
                    setTextDraft(moreInfo.job ?? '');
                    setTextError(null);
                    setActive({ mode: 'text', kind: 'job' });
                },
                maxLength: jobMax,
            },
            {
                key: 'education' as const,
                label: ENUM_LABELS.education,
                value: resolveEnumLabel('education', moreInfo.education, options),
                invalid: false,
                onOpen: () => setActive({ mode: 'enum', kind: 'education' }),
            },
            {
                key: 'field_of_study' as const,
                label: TEXT_LABELS.field_of_study,
                value: moreInfo.field_of_study,
                invalid: false,
                onOpen: () => {
                    setTextDraft(moreInfo.field_of_study ?? '');
                    setTextError(null);
                    setActive({ mode: 'text', kind: 'field_of_study' });
                },
                maxLength: studyMax,
            },
            {
                key: 'exercise' as const,
                label: ENUM_LABELS.exercise,
                value: resolveEnumLabel('exercise', moreInfo.exercise, options),
                invalid: false,
                onOpen: () => setActive({ mode: 'enum', kind: 'exercise' }),
            },
            {
                key: 'drinking' as const,
                label: ENUM_LABELS.drinking,
                value: resolveEnumLabel('drinking', moreInfo.drinking, options),
                invalid: false,
                onOpen: () => setActive({ mode: 'enum', kind: 'drinking' }),
            },
            {
                key: 'smoking' as const,
                label: ENUM_LABELS.smoking,
                value: resolveEnumLabel('smoking', moreInfo.smoking, options),
                invalid: false,
                onOpen: () => setActive({ mode: 'enum', kind: 'smoking' }),
            },
            {
                key: 'looking_for' as const,
                label: 'دنبال چی می‌گردی',
                value: lookingForDisplay,
                invalid: Boolean(editFieldErrors.edit_looking_for),
                onOpen: () => setActive({ mode: 'enum', kind: 'looking_for' }),
            },
        ];
    }, [
        editFieldErrors.edit_height,
        editFieldErrors.edit_looking_for,
        heightDisplay,
        lookingForDisplay,
        moreInfo.drinking,
        moreInfo.education,
        moreInfo.exercise,
        moreInfo.field_of_study,
        moreInfo.job,
        moreInfo.smoking,
        openHeightPicker,
        options,
    ]);

    const closePicker = useCallback(() => {
        if (saving) {
            return;
        }
        setActive(null);
        setTextError(null);
    }, [saving]);

    const runSave = useCallback(async (action: () => Promise<unknown>) => {
        if (saving) {
            return;
        }
        setSaving(true);
        try {
            await action();
            showToast('ذخیره شد.', 'success');
            setActive(null);
            setTextError(null);
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'ذخیره نشد، دوباره تلاش کن.', 'error');
        } finally {
            setSaving(false);
        }
    }, [saving, showToast]);

    const onPickEnum = useCallback((kind: EnumPickerKind, value: string | null) => {
        void runSave(async () => {
            if (kind === 'looking_for') {
                if (!value) {
                    throw new Error('یک گزینه انتخاب کن.');
                }
                await saveLookingForImmediate(value);
                refreshEditFieldError('edit_looking_for');
                return;
            }
            await saveMoreInfoEnumField(kind, value);
        });
    }, [runSave]);

    const onConfirmHeight = useCallback(() => {
        const height = clampHeightSlider(heightDraft);
        void runSave(async () => {
            await saveHeightImmediate(String(height));
            refreshEditFieldError('edit_height');
        });
    }, [clampHeightSlider, heightDraft, runSave]);

    const onConfirmText = useCallback(() => {
        if (!active || active.mode !== 'text') {
            return;
        }
        const kind = active.kind;
        const maxLength = options.text_fields[kind]?.max_length ?? 20;
        const trimmed = textDraft.trim();
        if (trimmed.length > maxLength) {
            setTextError(`حداکثر ${toFaDigits(maxLength)} نویسه.`);
            return;
        }
        void runSave(async () => {
            await saveMoreInfoTextField(kind, trimmed === '' ? null : trimmed);
        });
    }, [active, options, runSave, textDraft]);

    const enumSheet = useMemo(() => {
        if (!active || active.mode !== 'enum') {
            return null;
        }
        const kind = active.kind;
        if (kind === 'looking_for') {
            return {
                title: 'دنبال چی می‌گردی',
                options: LOOKING_FOR_OPTIONS.map((opt) => ({ id: opt.value, label: opt.label })),
                selected: editForm.looking_for || null,
                nullable: false,
            };
        }
        const catalog = options[kind];
        return {
            title: ENUM_LABELS[kind],
            options: catalog?.options ?? [],
            selected: moreInfo[kind],
            nullable: catalog?.nullable ?? true,
        };
    }, [active, editForm.looking_for, moreInfo, options]);

    const textModal = useMemo(() => {
        if (!active || active.mode !== 'text') {
            return null;
        }
        const maxLength = options.text_fields[active.kind]?.max_length ?? 20;
        return {
            title: TEXT_LABELS[active.kind],
            description: `حداکثر ${toFaDigits(maxLength)} نویسه — خالی بگذار تا پاک شود`,
            maxLength,
        };
    }, [active, options]);

    const heightModalOpen = active?.mode === 'height';

    return (
        <div className="ep-brutal__more-info">
            <div className="ep-brutal__divider" aria-hidden="true" />

            <div className="ep-brutal__more-info-head">
                <p className="ep-brutal__section-label">اطلاعات بیشتر</p>
                <p className="ep-brutal__section-sub">چیزهایی که بقیه معمولاً دوست دارن بدونن</p>
            </div>

            <ul className="ep-brutal__more-info-list" role="list">
                {rows.map((row) => (
                    <li key={row.key} className="ep-brutal__more-info-item">
                        <button
                            type="button"
                            className={`ep-brutal__more-info-row${row.invalid ? ' is-invalid' : ''}`}
                            data-field={
                                row.key === 'height'
                                    ? 'edit_height'
                                    : row.key === 'looking_for'
                                        ? 'edit_looking_for'
                                        : `edit_more_${row.key}`
                            }
                            onClick={row.onOpen}
                        >
                            <span className="ep-brutal__more-info-leading">
                                <span className="ep-brutal__more-info-icon" aria-hidden="true">
                                    {ROW_ICONS[row.key]}
                                </span>
                                <span className="ep-brutal__more-info-label">{row.label}</span>
                            </span>
                            <span className="ep-brutal__more-info-trailing">
                                <span
                                    className={
                                        row.value
                                            ? 'ep-brutal__more-info-value'
                                            : 'ep-brutal__more-info-value is-unset'
                                    }
                                >
                                    {row.value || UNSET_LABEL}
                                </span>
                                <IconChevronLeft width={16} height={16} aria-hidden="true" />
                            </span>
                        </button>
                    </li>
                ))}
            </ul>

            {enumSheet && active?.mode === 'enum'
                ? createPortal(
                    <div
                        className="modal-overlay open ep-brutal-more-overlay"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="ep-more-enum-title"
                        dir="rtl"
                        onClick={(event) => {
                            if (event.target === event.currentTarget) {
                                closePicker();
                            }
                        }}
                    >
                        <div className="ep-brutal-more-sheet">
                            <div className="ep-brutal-more-sheet__handle" aria-hidden="true" />
                            <div className="ep-brutal-more-sheet__head">
                                <h2 id="ep-more-enum-title" className="ep-brutal-more-sheet__title">
                                    {enumSheet.title}
                                </h2>
                                <button
                                    type="button"
                                    className="ep-brutal-more-sheet__close"
                                    aria-label="بستن"
                                    disabled={saving}
                                    onClick={closePicker}
                                >
                                    <IconClose width={18} height={18} />
                                </button>
                            </div>
                            <div className="ep-brutal-more-sheet__options" role="listbox">
                                {enumSheet.options.map((opt) => {
                                    const selected = enumSheet.selected === opt.id;
                                    return (
                                        <button
                                            key={opt.id}
                                            type="button"
                                            role="option"
                                            aria-selected={selected}
                                            className={`ep-brutal-more-sheet__option${selected ? ' is-selected' : ''}`}
                                            disabled={saving}
                                            onClick={() => onPickEnum(active.kind, opt.id)}
                                        >
                                            <span>{opt.label}</span>
                                            {selected ? <IconCheck width={14} height={14} aria-hidden="true" /> : null}
                                        </button>
                                    );
                                })}
                                {enumSheet.nullable ? (
                                    <button
                                        type="button"
                                        role="option"
                                        aria-selected={enumSheet.selected == null}
                                        className={`ep-brutal-more-sheet__option ep-brutal-more-sheet__option--clear${enumSheet.selected == null ? ' is-selected' : ''}`}
                                        disabled={saving}
                                        onClick={() => onPickEnum(active.kind, null)}
                                    >
                                        {CLEAR_LABEL}
                                    </button>
                                ) : null}
                            </div>
                            {saving ? (
                                <p className="ep-brutal-more-sheet__status" role="status">در حال ذخیره…</p>
                            ) : null}
                        </div>
                    </div>,
                    document.body,
                )
                : null}

            {textModal && active?.mode === 'text'
                ? createPortal(
                    <div
                        className="modal-overlay open ep-brutal-more-overlay"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="ep-more-text-title"
                        dir="rtl"
                        onClick={(event) => {
                            if (event.target === event.currentTarget) {
                                closePicker();
                            }
                        }}
                    >
                        <div className="ep-brutal-more-card">
                            <button
                                type="button"
                                className="ep-brutal-more-card__close"
                                aria-label="بستن"
                                disabled={saving}
                                onClick={closePicker}
                            >
                                <IconClose width={18} height={18} />
                            </button>
                            <h2 id="ep-more-text-title" className="ep-brutal-more-card__title">
                                {textModal.title}
                            </h2>
                            <p className="ep-brutal-more-card__desc">{textModal.description}</p>
                            <label className="ep-brutal-more-card__field">
                                <span className="visually-hidden">{textModal.title}</span>
                                <input
                                    type="text"
                                    className="ep-brutal__input"
                                    maxLength={textModal.maxLength}
                                    value={textDraft}
                                    disabled={saving}
                                    autoFocus
                                    onChange={(event) => {
                                        setTextError(null);
                                        setTextDraft(event.target.value.slice(0, textModal.maxLength));
                                    }}
                                />
                            </label>
                            {textError ? (
                                <p className="ep-brutal-more-card__error" role="alert">{textError}</p>
                            ) : null}
                            <div className="ep-brutal-more-card__actions">
                                <button
                                    type="button"
                                    className="ep-brutal-more-card__btn ep-brutal-more-card__btn--primary"
                                    disabled={saving}
                                    onClick={onConfirmText}
                                >
                                    {saving ? 'در حال ذخیره…' : 'تأیید'}
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )
                : null}

            {heightModalOpen
                ? createPortal(
                    <div
                        className="modal-overlay open ep-brutal-more-overlay"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="ep-more-height-title"
                        dir="rtl"
                        onClick={(event) => {
                            if (event.target === event.currentTarget) {
                                closePicker();
                            }
                        }}
                    >
                        <div className="ep-brutal-more-card ep-brutal-more-card--height">
                            <button
                                type="button"
                                className="ep-brutal-more-card__close"
                                aria-label="بستن"
                                disabled={saving}
                                onClick={closePicker}
                            >
                                <IconClose width={18} height={18} />
                            </button>
                            <h2 id="ep-more-height-title" className="ep-brutal-more-card__title">
                                قد
                            </h2>
                            <p className="ep-brutal-more-card__desc">
                                اسلایدر را بکش تا قدت را انتخاب کنی
                            </p>
                            <div className="ep-brutal-height-picker" aria-live="polite">
                                <p className="ep-brutal-height-picker__value">
                                    <span className="ep-brutal-height-picker__digits">
                                        {toFaDigits(heightDraft)}
                                    </span>
                                    <span className="ep-brutal-height-picker__unit">cm</span>
                                </p>
                                <HeightSlider
                                    min={HEIGHT_SLIDER.min}
                                    max={HEIGHT_SLIDER.max}
                                    value={heightDraft}
                                    onChange={setHeightDraft}
                                    disabled={saving}
                                    aria-label="انتخاب قد"
                                />
                                <div className="ep-brutal-height-picker__bounds" aria-hidden="true">
                                    <span>{toFaDigits(HEIGHT_SLIDER.min)}</span>
                                    <span>{toFaDigits(HEIGHT_SLIDER.max)}</span>
                                </div>
                            </div>
                            <div className="ep-brutal-more-card__actions">
                                <button
                                    type="button"
                                    className="ep-brutal-more-card__btn ep-brutal-more-card__btn--primary"
                                    disabled={saving}
                                    onClick={onConfirmHeight}
                                >
                                    {saving ? 'در حال ذخیره…' : 'تأیید'}
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )
                : null}
        </div>
    );
}
