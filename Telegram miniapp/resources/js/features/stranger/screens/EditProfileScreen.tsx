import { useEffect, useMemo, useRef, useState } from 'react';
import { JalaliBirthdayWheel } from '@/components/JalaliBirthdayWheel';
import { EditProfileScreenSkeleton } from '@/components/ui/Skeleton';
import { SearchableSelect } from '@/components/ui/SearchableSelect';
import {
    IconCheck,
    IconChevronLeft,
    IconTrash,
} from '@/components/ui/AppIcon';
import {
    defaultJalaliBirthParts,
    isValidBirthParts,
    type JalaliBirthParts,
} from '@/features/onboarding/helpers';
import {
    displayNameErrorMessage,
    validateDisplayName,
} from '@/platform/lib/displayName';
import {
    BIO_MAX_LENGTH,
    deleteEditPhotoImmediate,
    loadCitiesForProvinceSlug,
    refreshEditFieldError,
    saveBioImmediate,
    saveBirthDateImmediate,
    saveDisplayNameImmediate,
    saveLocationImmediate,
    touchEditField,
    uploadEditPhotoImmediate,
} from '@/features/stranger/controllers/editProfileController';
import {
    OWN_TAG_CATEGORIES,
    OWN_TAG_CATEGORY_LABELS,
    openOwnTagsWizard,
} from '@/features/stranger/controllers/ownTagsController';
import { goBack } from '@/features/stranger/controllers/navigationController';
import { openFaq } from '@/features/stranger/controllers/legalController';
import {
    sortEditPhotosForDisplay,
    splitEditPhotos,
    type EditPhotoEntry,
} from '@/features/stranger/helpers/photoEditHelpers';
import { MAX_AVATAR_BYTES } from '@/features/stranger/helpers';
import { useTelegramWebApp } from '@/platform/telegram/TelegramWebAppProvider';
import { MoreInfoSection } from '../components/MoreInfoSection';
import { useStrangerStore } from '../state/strangerStore';

function previewForEntry(entry: EditPhotoEntry): string {
    return entry.kind === 'existing' ? entry.url : entry.previewUrl;
}

function toFaDigits(value: number): string {
    return value.toLocaleString('fa-IR');
}

function validatePhotoFile(file: File): string | null {
    if (file.size > MAX_AVATAR_BYTES) {
        return 'حجم عکس باید کمتر از ۲۵ مگابایت باشد.';
    }
    if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) {
        return 'فرمت باید jpg، png یا webp باشد.';
    }
    return null;
}

type PhotoPickerTarget =
    | { kind: 'primary'; replaceId: number | null }
    | { kind: 'secondary'; replaceId: number | null; slotIndex: number };

type PhotoSlotBusy =
    | { kind: 'primary'; previewUrl: string | null; mode: 'upload' | 'delete' }
    | { kind: 'secondary'; slotIndex: number; previewUrl: string | null; mode: 'upload' | 'delete' }
    | null;

function PhotoSlotProgress({ progress, label }: { progress: number; label: string }) {
    return (
        <div className="ep-photo-gallery__upload" aria-hidden="true">
            <div className="ep-photo-gallery__upload-track">
                <div
                    className="ep-photo-gallery__upload-fill"
                    style={{ width: `${Math.max(6, Math.min(100, progress))}%` }}
                />
            </div>
            <span className="ep-photo-gallery__upload-label">{label}</span>
        </div>
    );
}

function PrimaryPhotoGallery() {
    const editPhotos = useStrangerStore((s) => s.editPhotos);
    const maxProfilePhotos = useStrangerStore((s) => s.maxProfilePhotos);
    const showToast = useStrangerStore((s) => s.showToast);
    const photosInvalid = useStrangerStore((s) => Boolean(s.editFieldErrors.edit_photos));
    const fileInputRef = useRef<HTMLInputElement>(null);
    const pickerTargetRef = useRef<PhotoPickerTarget | null>(null);
    const photoBusyRef = useRef(false);
    const progressTimerRef = useRef<number | null>(null);
    const previewUrlRef = useRef<string | null>(null);
    const [slotBusy, setSlotBusy] = useState<PhotoSlotBusy>(null);
    const [uploadProgress, setUploadProgress] = useState(0);

    const { primary, secondaries } = splitEditPhotos(editPhotos);
    const secondarySlots = Math.max(0, maxProfilePhotos - 1);
    const photoBusy = slotBusy != null;

    const clearProgressTimer = () => {
        if (progressTimerRef.current != null) {
            window.clearInterval(progressTimerRef.current);
            progressTimerRef.current = null;
        }
    };

    const revokePreview = () => {
        if (previewUrlRef.current) {
            URL.revokeObjectURL(previewUrlRef.current);
            previewUrlRef.current = null;
        }
    };

    const startProgress = () => {
        clearProgressTimer();
        setUploadProgress(8);
        progressTimerRef.current = window.setInterval(() => {
            setUploadProgress((prev) => {
                if (prev >= 88) {
                    return prev;
                }
                const step = prev < 40 ? 7 : prev < 70 ? 4 : 2;
                return Math.min(88, prev + step);
            });
        }, 180);
    };

    const finishBusy = () => {
        clearProgressTimer();
        setUploadProgress(100);
        window.setTimeout(() => {
            photoBusyRef.current = false;
            revokePreview();
            setSlotBusy(null);
            setUploadProgress(0);
        }, 220);
    };

    const openPicker = (target: PhotoPickerTarget) => {
        if (photoBusyRef.current) return;
        pickerTargetRef.current = target;
        fileInputRef.current?.click();
    };

    const onFile = (event: React.ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file || photoBusyRef.current) return;
        const err = validatePhotoFile(file);
        if (err) {
            showToast(err, 'error');
            return;
        }

        const target = pickerTargetRef.current;
        pickerTargetRef.current = null;
        if (!target) return;

        revokePreview();
        const previewUrl = URL.createObjectURL(file);
        previewUrlRef.current = previewUrl;

        photoBusyRef.current = true;
        setSlotBusy(
            target.kind === 'primary'
                ? { kind: 'primary', previewUrl, mode: 'upload' }
                : { kind: 'secondary', slotIndex: target.slotIndex, previewUrl, mode: 'upload' },
        );
        startProgress();

        void (async () => {
            try {
                await uploadEditPhotoImmediate(file, {
                    asPrimary: target.kind === 'primary',
                    replaceExistingId: target.replaceId,
                });
                showToast('ذخیره شد.', 'success');
            } catch (uploadErr) {
                showToast(
                    uploadErr instanceof Error ? uploadErr.message : 'ذخیره عکس ناموفق بود.',
                    'error',
                );
            } finally {
                finishBusy();
            }
        })();
    };

    const onDeleteSecondary = (entry: EditPhotoEntry, slotIndex: number) => {
        if (photoBusyRef.current) return;
        const ordered = sortEditPhotosForDisplay(useStrangerStore.getState().editPhotos);
        const index = ordered.findIndex((item) => (
            entry.kind === 'existing' && item.kind === 'existing' && item.id === entry.id
        ));
        if (index < 0) return;

        photoBusyRef.current = true;
        setSlotBusy({ kind: 'secondary', slotIndex, previewUrl: null, mode: 'delete' });
        startProgress();

        void (async () => {
            try {
                await deleteEditPhotoImmediate(index);
                showToast('ذخیره شد.', 'success');
            } catch (deleteErr) {
                showToast(
                    deleteErr instanceof Error ? deleteErr.message : 'حذف عکس ناموفق بود.',
                    'error',
                );
            } finally {
                finishBusy();
            }
        })();
    };

    useEffect(() => () => {
        clearProgressTimer();
        revokePreview();
    }, []);

    const emptySecondaryCount = Math.max(0, secondarySlots - secondaries.length);
    const emptySlots = Array.from({ length: emptySecondaryCount }, (_, i) => i);
    const primaryUploading = slotBusy?.kind === 'primary';
    const primaryPreview = primaryUploading ? slotBusy.previewUrl : null;

    return (
        <section
            className={`ep-photo-gallery${photosInvalid ? ' is-invalid' : ''}${photoBusy ? ' is-busy' : ''}`}
            data-field="edit_photos"
            aria-busy={photoBusy}
        >
            <input
                ref={fileInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                hidden
                onChange={onFile}
            />

            <div className="ep-photo-gallery__grid">
                <button
                    type="button"
                    className={[
                        'ep-photo-gallery__slot',
                        'ep-photo-gallery__slot--primary',
                        primary || primaryPreview ? '' : 'is-empty',
                        primaryUploading ? 'is-uploading' : '',
                    ].filter(Boolean).join(' ')}
                    aria-label={primary ? 'جایگزینی عکس اصلی' : 'افزودن عکس اصلی با چهره'}
                    disabled={photoBusy}
                    onClick={() => openPicker({
                        kind: 'primary',
                        replaceId: primary?.kind === 'existing' ? primary.id : null,
                    })}
                >
                    {primaryPreview || primary ? (
                        <>
                            <img
                                src={primaryPreview || (primary ? previewForEntry(primary) : '')}
                                alt=""
                                draggable={false}
                            />
                            <span className="ep-photo-gallery__badge">اصلی</span>
                        </>
                    ) : (
                        <span className="ep-photo-gallery__primary-empty">
                            <span className="ep-photo-gallery__plus" aria-hidden="true">+</span>
                            <span>عکس با چهره اینجا قرار بگیرد</span>
                        </span>
                    )}
                    {primaryUploading ? (
                        <PhotoSlotProgress
                            progress={uploadProgress}
                            label={slotBusy.mode === 'delete' ? 'در حال حذف…' : 'در حال آپلود…'}
                        />
                    ) : null}
                </button>

                {secondaries.map((photo, slotIndex) => {
                    const uploading = slotBusy?.kind === 'secondary' && slotBusy.slotIndex === slotIndex;
                    const preview = uploading ? slotBusy.previewUrl : null;
                    return (
                        <div
                            key={photo.kind === 'existing' ? `existing-${photo.id}` : `pending-${photo.clientId}`}
                            className={[
                                'ep-photo-gallery__slot',
                                'ep-photo-gallery__slot--secondary',
                                uploading ? 'is-uploading' : '',
                            ].filter(Boolean).join(' ')}
                        >
                            <button
                                type="button"
                                className="ep-photo-gallery__hit"
                                aria-label="جایگزینی عکس"
                                disabled={photoBusy}
                                onClick={() => openPicker({
                                    kind: 'secondary',
                                    replaceId: photo.kind === 'existing' ? photo.id : null,
                                    slotIndex,
                                })}
                            >
                                <img
                                    src={preview || previewForEntry(photo)}
                                    alt=""
                                    draggable={false}
                                />
                            </button>
                            {photo.kind === 'existing' && !uploading ? (
                                <button
                                    type="button"
                                    className="ep-photo-gallery__delete"
                                    aria-label="حذف عکس"
                                    disabled={photoBusy}
                                    onClick={() => onDeleteSecondary(photo, slotIndex)}
                                >
                                    <IconTrash width={14} height={14} />
                                </button>
                            ) : null}
                            {uploading ? (
                                <PhotoSlotProgress
                                    progress={uploadProgress}
                                    label={slotBusy.mode === 'delete' ? 'در حال حذف…' : 'در حال آپلود…'}
                                />
                            ) : null}
                        </div>
                    );
                })}

                {emptySlots.map((slot) => {
                    const slotIndex = secondaries.length + slot;
                    const uploading = slotBusy?.kind === 'secondary' && slotBusy.slotIndex === slotIndex;
                    const preview = uploading ? slotBusy.previewUrl : null;
                    return (
                        <button
                            key={`empty-secondary-${slot}`}
                            type="button"
                            className={[
                                'ep-photo-gallery__slot',
                                'ep-photo-gallery__slot--secondary',
                                preview ? '' : 'is-empty',
                                uploading ? 'is-uploading' : '',
                            ].filter(Boolean).join(' ')}
                            aria-label="افزودن عکس"
                            disabled={photoBusy}
                            onClick={() => openPicker({
                                kind: 'secondary',
                                replaceId: null,
                                slotIndex,
                            })}
                        >
                            {preview ? (
                                <img src={preview} alt="" draggable={false} />
                            ) : (
                                <span className="ep-photo-gallery__plus" aria-hidden="true">+</span>
                            )}
                            {uploading ? (
                                <PhotoSlotProgress
                                    progress={uploadProgress}
                                    label="در حال آپلود…"
                                />
                            ) : null}
                        </button>
                    );
                })}
            </div>
            <span className="error ep-brutal__error">حداقل یک عکس اضافه کن.</span>
        </section>
    );
}

export function EditProfileScreen() {
    const { webApp } = useTelegramWebApp();
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const editForm = useStrangerStore((s) => s.editForm);
    const editFieldErrors = useStrangerStore((s) => s.editFieldErrors);
    const editLoading = useStrangerStore((s) => s.editLoading);
    const provinces = useStrangerStore((s) => s.provinces);
    const cities = useStrangerStore((s) => s.cities);
    const citiesLoading = useStrangerStore((s) => s.citiesLoading);
    const setEditForm = useStrangerStore((s) => s.setEditForm);
    const showToast = useStrangerStore((s) => s.showToast);

    const [ageOpen, setAgeOpen] = useState(false);
    const [basicFieldSaving, setBasicFieldSaving] = useState(false);
    const birthBoxRef = useRef<HTMLDivElement>(null);
    const basicSaveLockRef = useRef(false);

    const verified = Boolean(cachedProfile?.is_verified);

    const birthParts: JalaliBirthParts | null = editForm.birth_year > 0
        && editForm.birth_month > 0
        && editForm.birth_day > 0
        ? {
            year: editForm.birth_year,
            month: editForm.birth_month,
            day: editForm.birth_day,
        }
        : null;

    const runBasicSave = async (action: () => Promise<unknown>) => {
        if (basicSaveLockRef.current) {
            return;
        }
        basicSaveLockRef.current = true;
        setBasicFieldSaving(true);
        try {
            const saved = await action();
            if (saved != null) {
                showToast('ذخیره شد.', 'success');
            }
        } catch (err) {
            showToast(err instanceof Error ? err.message : 'ذخیره نشد، دوباره تلاش کن.', 'error');
        } finally {
            basicSaveLockRef.current = false;
            setBasicFieldSaving(false);
        }
    };

    const persistDisplayName = () => {
        touchEditField('edit_display_name');
        const name = useStrangerStore.getState().editForm.display_name;
        if (!validateDisplayName(name).ok) {
            return;
        }
        void runBasicSave(async () => saveDisplayNameImmediate(name));
    };

    const persistBio = () => {
        touchEditField('edit_bio');
        const { editForm: form, profileComplete: complete } = useStrangerStore.getState();
        const trimmed = form.bio.trim();
        if (trimmed.length > BIO_MAX_LENGTH) {
            return;
        }
        if (!trimmed && !complete) {
            return;
        }
        void runBasicSave(async () => saveBioImmediate(form.bio));
    };

    const closeAgePicker = () => {
        setAgeOpen(false);
        if (verified) {
            return;
        }
        const form = useStrangerStore.getState().editForm;
        const parts: JalaliBirthParts | null = form.birth_year > 0
            && form.birth_month > 0
            && form.birth_day > 0
            ? {
                year: form.birth_year,
                month: form.birth_month,
                day: form.birth_day,
            }
            : null;
        touchEditField('edit_birth_date');
        if (!parts || !isValidBirthParts(parts)) {
            return;
        }
        void runBasicSave(async () => saveBirthDateImmediate(parts));
    };

    const closeAgePickerRef = useRef(closeAgePicker);
    closeAgePickerRef.current = closeAgePicker;

    useEffect(() => {
        if (!ageOpen || verified) {
            return;
        }
        const onPointerDown = (event: PointerEvent) => {
            const target = event.target as Node | null;
            if (!target) return;
            if (birthBoxRef.current?.contains(target)) return;
            closeAgePickerRef.current();
        };
        document.addEventListener('pointerdown', onPointerDown, true);
        return () => document.removeEventListener('pointerdown', onPointerDown, true);
    }, [ageOpen, verified]);

    const provinceOptions = useMemo(
        () => provinces.map((province) => ({
            value: province.name_en,
            label: province.name_fa || province.name_en,
        })),
        [provinces],
    );

    const cityOptions = useMemo(
        () => cities.map((city) => ({
            value: city.name_en,
            label: city.name_fa || city.name_en,
        })),
        [cities],
    );

    const tagCategoryRows = useMemo(() => {
        const counts = new Map<string, number>();
        for (const tag of editForm.own_tags_preview) {
            const category = tag.category || '';
            if (!category) continue;
            counts.set(category, (counts.get(category) ?? 0) + 1);
        }
        return OWN_TAG_CATEGORIES.map((id) => {
            const count = counts.get(id) ?? 0;
            return {
                id,
                label: OWN_TAG_CATEGORY_LABELS[id] ?? id,
                done: count > 0,
            };
        });
    }, [editForm.own_tags_preview]);

    const tagCategoriesDone = tagCategoryRows.filter((row) => row.done).length;

    const editTextBaseline = useStrangerStore((s) => s.editTextBaseline);
    const locationDirty = Boolean(
        editForm.province
        && editForm.city
        && (
            !editTextBaseline
            || editTextBaseline.province !== editForm.province
            || editTextBaseline.city !== editForm.city
        ),
    );
    const [locationSaving, setLocationSaving] = useState(false);

    const onProvinceChange = async (provinceSlug: string) => {
        setEditForm({ province: provinceSlug, city: '' });
        refreshEditFieldError('edit_province');
        refreshEditFieldError('edit_city');
        if (provinceSlug) {
            await loadCitiesForProvinceSlug(provinceSlug);
        }
    };

    const onBirthChange = (next: JalaliBirthParts) => {
        setEditForm({
            birth_year: next.year,
            birth_month: next.month,
            birth_day: next.day,
        });
        refreshEditFieldError('edit_birth_date');
    };

    const onSaveLocation = () => {
        if (locationSaving || !locationDirty) return;
        setLocationSaving(true);
        void (async () => {
            try {
                const saved = await saveLocationImmediate();
                if (saved != null) {
                    showToast('ذخیره شد.', 'success');
                }
            } catch (err) {
                showToast(err instanceof Error ? err.message : 'ذخیره مکان ناموفق بود.', 'error');
            } finally {
                setLocationSaving(false);
            }
        })();
    };

    if (editLoading) {
        return <EditProfileScreenSkeleton />;
    }

    return (
        <section
            id="section-edit"
            className="screen active edit-profile-screen edit-profile-screen--brutal"
        >
            <div id="edit-form" className="ep-brutal">
                <header className="ep-brutal__header">
                    <button
                        type="button"
                        className="ep-brutal__icon-btn ep-brutal__icon-btn--back"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="ep-brutal__title">ویرایش پروفایل</h1>
                    <button
                        type="button"
                        className="ep-brutal__icon-btn ep-brutal__icon-btn--help"
                        aria-label="راهنما"
                        onClick={() => openFaq()}
                    >
                        ?
                    </button>
                </header>

                <PrimaryPhotoGallery />

                <div className="ep-brutal__divider" aria-hidden="true" />
                <div className="ep-brutal__section-head">
                    <p className="ep-brutal__section-label">اطلاعات پایه</p>
                    <p className="ep-brutal__section-sub">نام، بایو، سن و تگ‌هات همیشه باید پر باشن</p>
                </div>

                <div
                    className={`ep-brutal__field${editFieldErrors.edit_display_name ? ' is-invalid' : ''}`}
                    data-field="edit_display_name"
                >
                    <input
                        id="edit_display_name"
                        name="display_name"
                        type="text"
                        maxLength={64}
                        autoComplete="nickname"
                        placeholder="نام"
                        className="ep-brutal__input ep-brutal__input--center"
                        value={editForm.display_name}
                        disabled={basicFieldSaving}
                        onChange={(e) => {
                            setEditForm({ display_name: e.target.value });
                            refreshEditFieldError('edit_display_name');
                        }}
                        onBlur={() => {
                            persistDisplayName();
                        }}
                    />
                    <span className="error">{displayNameErrorMessage(editForm.display_name)}</span>
                </div>

                <div
                    className={`ep-brutal__field ep-brutal__field--bio${editFieldErrors.edit_bio ? ' is-invalid' : ''}`}
                    data-field="edit_bio"
                >
                    <textarea
                        id="edit_bio"
                        name="bio"
                        className="ep-brutal__textarea"
                        placeholder="بایو"
                        maxLength={BIO_MAX_LENGTH}
                        rows={2}
                        value={editForm.bio}
                        disabled={basicFieldSaving}
                        onChange={(e) => {
                            setEditForm({ bio: e.target.value });
                            refreshEditFieldError('edit_bio');
                        }}
                        onBlur={() => {
                            persistBio();
                        }}
                    />
                    <span className="error">یه چیزی درباره خودت بنویس.</span>
                </div>

                <div
                    className={`ep-brutal__field ep-brutal__field--age${editFieldErrors.edit_birth_date ? ' is-invalid' : ''}`}
                    data-field="edit_birth_date"
                >
                    <div
                        ref={birthBoxRef}
                        className={[
                            'ep-brutal__birth',
                            ageOpen ? 'is-open' : '',
                            verified ? 'is-locked' : '',
                        ].filter(Boolean).join(' ')}
                        role={ageOpen || verified ? undefined : 'button'}
                        tabIndex={verified || ageOpen ? -1 : 0}
                        aria-expanded={verified ? undefined : ageOpen}
                        aria-label="تاریخ تولد"
                        onClick={() => {
                            if (verified || ageOpen) return;
                            if (!birthParts) {
                                const next = defaultJalaliBirthParts();
                                setEditForm({
                                    birth_year: next.year,
                                    birth_month: next.month,
                                    birth_day: next.day,
                                });
                            }
                            setAgeOpen(true);
                        }}
                        onKeyDown={(event) => {
                            if (verified || ageOpen) return;
                            if (event.key === 'Enter' || event.key === ' ') {
                                event.preventDefault();
                                if (!birthParts) {
                                    const next = defaultJalaliBirthParts();
                                    setEditForm({
                                        birth_year: next.year,
                                        birth_month: next.month,
                                        birth_day: next.day,
                                    });
                                }
                                setAgeOpen(true);
                            }
                        }}
                    >
                        {birthParts || ageOpen ? (
                            <JalaliBirthdayWheel
                                value={birthParts ?? defaultJalaliBirthParts()}
                                onChange={onBirthChange}
                                collapsed={!ageOpen}
                                disabled={verified}
                                webApp={webApp}
                                className="ep-brutal__birth-wheel"
                            />
                        ) : (
                            <span className="ep-brutal__birth-placeholder">روز ماه سال</span>
                        )}
                    </div>
                    <span className="error">سن باید بین ۱۶ تا ۸۰ باشد.</span>
                </div>

                <div
                    className={`ep-brutal__tags${editFieldErrors.edit_own_tags ? ' is-invalid' : ''}`}
                    data-field="edit_own_tags"
                >
                    <div className="ep-brutal__tags-head">
                        <h2 className="ep-brutal__tags-title">تگ‌های من</h2>
                        <span className="ep-brutal__tags-counter" aria-label={`${toFaDigits(tagCategoriesDone)} از ${toFaDigits(tagCategoryRows.length)}`}>
                            {toFaDigits(tagCategoriesDone)}
                            <span className="ep-brutal__tags-counter-sep">/</span>
                            {toFaDigits(tagCategoryRows.length)}
                        </span>
                    </div>

                    <ul className="ep-brutal__tag-grid" role="list">
                        {tagCategoryRows.map((row) => (
                            <li
                                key={row.id}
                                className={`ep-brutal__tag-cell${row.done ? ' is-done' : ''}`}
                                aria-label={`${row.label}: ${row.done ? 'تکمیل شده' : 'ناقص'}`}
                            >
                                <span
                                    className={`ep-brutal__tag-cell-check${row.done ? ' is-on' : ''}`}
                                    aria-hidden="true"
                                >
                                    {row.done ? <IconCheck width={12} height={12} /> : null}
                                </span>
                                <span className="ep-brutal__tag-cell-name">{row.label}</span>
                            </li>
                        ))}
                    </ul>

                    <button
                        type="button"
                        className="ep-brutal__tags-edit"
                        onClick={() => {
                            void openOwnTagsWizard();
                        }}
                    >
                        ویرایش تگ‌ها
                    </button>

                    <span className="error">حداقل یک ویژگی انتخاب کن.</span>
                </div>

                <div className="ep-brutal__divider" aria-hidden="true" />

                <div className="ep-brutal__section-head">
                    <p className="ep-brutal__section-label">موقعیت</p>
                    <p className="ep-brutal__section-sub">استان و شهر محل زندگی‌ت رو مشخص کن</p>
                </div>

                <div className="ep-brutal__location" data-field="edit_location">
                    <div
                        className={`ep-brutal__field${editFieldErrors.edit_province ? ' is-invalid' : ''}`}
                        data-field="edit_province"
                    >
                        <SearchableSelect
                            value={editForm.province}
                            onChange={(province) => {
                                void onProvinceChange(province);
                            }}
                            options={provinceOptions}
                            placeholder="استان"
                            searchPlaceholder="جستجوی استان…"
                            emptyLabel="استانی پیدا نشد"
                            className="ep-brutal__select"
                        />
                        <span className="error">استان را انتخاب کن.</span>
                    </div>

                    <div
                        className={`ep-brutal__field${editFieldErrors.edit_city ? ' is-invalid' : ''}`}
                        data-field="edit_city"
                    >
                        <SearchableSelect
                            value={editForm.city}
                            onChange={(city) => {
                                setEditForm({ city });
                                refreshEditFieldError('edit_city');
                            }}
                            options={cityOptions}
                            placeholder="شهر"
                            searchPlaceholder="جستجوی شهر…"
                            emptyLabel="شهری پیدا نشد"
                            disabled={!editForm.province || citiesLoading}
                            loading={citiesLoading}
                            className="ep-brutal__select"
                        />
                        <span className="error">شهر را انتخاب کن.</span>
                    </div>

                    {editForm.province && editForm.city ? (
                        <button
                            type="button"
                            className={`ep-brutal__location-save${locationDirty && !locationSaving ? ' is-ready' : ''}`}
                            disabled={!locationDirty || locationSaving}
                            onClick={onSaveLocation}
                        >
                            {locationSaving ? 'در حال ذخیره…' : 'ذخیره مکان'}
                        </button>
                    ) : null}
                </div>

                <MoreInfoSection />
            </div>
        </section>
    );
}
