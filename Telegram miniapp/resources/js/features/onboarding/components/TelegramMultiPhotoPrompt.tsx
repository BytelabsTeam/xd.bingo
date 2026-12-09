import { useEffect, useRef, useState } from 'react';
import type { AiOnboardingPhoto, OnboardingPhotoImportResult, TelegramPhotoPreview } from '@/platform/api/types';
import { DEFAULT_MAX_PROFILE_PHOTOS } from '@/features/onboarding/helpers';

const ACCEPTED_IMAGE_TYPES = /^image\/(jpeg|png|webp|gif)$/i;

type LocalUpload = {
    clientId: string;
    file: File;
    previewUrl: string;
};

function validatePhotoFile(file: File): string | null {
    if (!ACCEPTED_IMAGE_TYPES.test(file.type)) {
        return 'فرمت عکس باید jpg، png، webp یا gif باشد.';
    }

    return null;
}

let nextUploadId = 0;

function createUploadId(): string {
    nextUploadId += 1;
    return `upload-${nextUploadId}`;
}

function RemoveButton({ onRemove, disabled }: { onRemove: () => void; disabled: boolean }) {
    return (
        <button
            type="button"
            className="ai-ob-tg-card__remove"
            aria-label="حذف عکس"
            disabled={disabled}
            onPointerDown={(event) => event.stopPropagation()}
            onClick={(event) => {
                event.stopPropagation();
                event.preventDefault();
                if (!disabled) {
                    onRemove();
                }
            }}
        >
            <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true">
                <path
                    d="M6 6 L18 18 M18 6 L6 18"
                    stroke="currentColor"
                    strokeWidth="2.2"
                    strokeLinecap="round"
                />
            </svg>
        </button>
    );
}

function SelectedBadge() {
    return (
        <span className="ai-ob-tg-card__check" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="12" height="12">
                <path
                    d="M5 12.5 L10 17.5 L19 7"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2.6"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            </svg>
        </span>
    );
}

/**
 * Unified onboarding photo sheet. Telegram profile previews are shown as
 * toggleable options (none selected by default). Gallery uploads are included
 * until removed. Confirm imports selected Telegram indices plus uploads.
 */
export function TelegramMultiPhotoPrompt({
    previews,
    busy,
    maxPhotos = DEFAULT_MAX_PROFILE_PHOTOS,
    existingCount = 0,
    storedPhotos = [],
    noFaceDetected = false,
    onConfirm,
    onSkip,
    brutal = false,
}: {
    previews: TelegramPhotoPreview[];
    busy: boolean;
    /** Absolute gallery cap from Core (`ai_onboarding_max_photos`). */
    maxPhotos?: number;
    /** Photos already stored on the profile (count toward the cap). */
    existingCount?: number;
    /** Already-persisted gallery thumbnails (shown as fixed tiles in the sheet). */
    storedPhotos?: AiOnboardingPhoto[];
    /** Shown when a prior import batch had face rejections. */
    noFaceDetected?: boolean;
    /**
     * Called with selected Telegram indices (ascending) and gallery files.
     * On `keepAcceptedInPicker`, only rejected tiles are removed; accepted stay
     * selected so the member can Save again without re-picking.
     */
    onConfirm: (indices: number[], files: File[]) => Promise<OnboardingPhotoImportResult | null> | OnboardingPhotoImportResult | null;
    /** Optional skip when Core marks the photo step skippable. */
    onSkip?: () => void;
    brutal?: boolean;
}) {
    const fileInputRef = useRef<HTMLInputElement>(null);
    const localUploadsRef = useRef<LocalUpload[]>([]);
    const capacity = Math.max(1, Math.floor(maxPhotos));

    const [selectedTelegram, setSelectedTelegram] = useState<TelegramPhotoPreview[]>([]);
    const [localUploads, setLocalUploads] = useState<LocalUpload[]>([]);
    const [selectionError, setSelectionError] = useState('');

    localUploadsRef.current = localUploads;

    useEffect(() => {
        return () => {
            localUploadsRef.current.forEach((upload) => URL.revokeObjectURL(upload.previewUrl));
        };
    }, []);

    // Drop selection for TG tiles removed after face reject / filter.
    useEffect(() => {
        const allowed = new Set(previews.map((preview) => preview.index));
        setSelectedTelegram((prev) => prev.filter((item) => allowed.has(item.index)));
    }, [previews]);

    const totalCount = selectedTelegram.length + localUploads.length;
    const storedCount = Math.max(existingCount, storedPhotos.length);
    const galleryTotal = storedCount + totalCount;
    const remainingSlots = Math.max(0, capacity - galleryTotal);
    const canConfirm = totalCount > 0;

    const limitMessage = `شما میتوانید حداکثر ${capacity.toLocaleString('fa-IR')} تصویر ارسال کنید`;

    const isTelegramSelected = (index: number) =>
        selectedTelegram.some((preview) => preview.index === index);

    const toggleTelegram = (preview: TelegramPhotoPreview) => {
        if (busy) {
            return;
        }

        if (isTelegramSelected(preview.index)) {
            setSelectedTelegram((prev) => prev.filter((item) => item.index !== preview.index));
            setSelectionError('');
            return;
        }

        if (remainingSlots <= 0) {
            setSelectionError(limitMessage);
            return;
        }

        setSelectedTelegram((prev) =>
            [...prev, preview].sort((a, b) => a.index - b.index),
        );
        setSelectionError('');
    };

    const openFilePicker = () => {
        if (busy) {
            return;
        }

        if (remainingSlots <= 0) {
            setSelectionError(limitMessage);
            return;
        }

        setSelectionError('');
        fileInputRef.current?.click();
    };

    const handleFilesSelected = (fileList: FileList | null) => {
        if (!fileList || fileList.length === 0 || busy) {
            return;
        }

        const files = Array.from(fileList);
        let remaining = Math.max(
            0,
            capacity - storedCount - selectedTelegram.length - localUploadsRef.current.length,
        );
        const accepted: LocalUpload[] = [];
        let firstError: string | null = null;

        for (const file of files) {
            if (remaining <= 0) {
                firstError ??= limitMessage;
                break;
            }

            const validationError = validatePhotoFile(file);
            if (validationError) {
                firstError ??= validationError;
                continue;
            }

            accepted.push({
                clientId: createUploadId(),
                file,
                previewUrl: URL.createObjectURL(file),
            });
            remaining -= 1;
        }

        if (accepted.length > 0) {
            setLocalUploads((prev) => [...prev, ...accepted]);
        }

        setSelectionError(firstError ?? '');

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const removeUpload = (clientId: string) => {
        if (busy) {
            return;
        }

        setLocalUploads((prev) => {
            const target = prev.find((upload) => upload.clientId === clientId);
            if (target) {
                URL.revokeObjectURL(target.previewUrl);
            }
            return prev.filter((upload) => upload.clientId !== clientId);
        });
        setSelectionError('');
    };

    const clearSubmittedLocals = () => {
        setLocalUploads((prev) => {
            prev.forEach((upload) => URL.revokeObjectURL(upload.previewUrl));
            return [];
        });
    };

    const removeRejectedLocals = (rejectedIndexes: number[]) => {
        if (rejectedIndexes.length === 0) {
            return;
        }
        const reject = new Set(rejectedIndexes);
        setLocalUploads((prev) => {
            const next: LocalUpload[] = [];
            prev.forEach((upload, index) => {
                if (reject.has(index)) {
                    URL.revokeObjectURL(upload.previewUrl);
                } else {
                    next.push(upload);
                }
            });
            return next;
        });
    };

    const handleConfirm = async () => {
        if (busy || !canConfirm) {
            return;
        }

        const submittedIndices = selectedTelegram.map((preview) => preview.index);
        const submittedFiles = localUploads.map((upload) => upload.file);
        const result = await onConfirm(submittedIndices, submittedFiles);

        if (!result) {
            return;
        }

        if (result.keepAcceptedInPicker) {
            // Drop only face-failed tiles; accepted stay selected for another Save.
            removeRejectedLocals(result.rejectedLocalIndexes);
            const rejectedTg = new Set(result.rejectedTelegramIndices);
            setSelectedTelegram((prev) => prev.filter((item) => !rejectedTg.has(item.index)));
            setSelectionError('');
            return;
        }

        // Accepted persisted → status.photos; clear all submitted pending tiles.
        clearSubmittedLocals();
        const submitted = new Set(result.submittedTelegramIndices);
        setSelectedTelegram((prev) => prev.filter((item) => !submitted.has(item.index)));
        setSelectionError('');
    };

    return (
        <div className={`ai-ob-photo-prompt ai-ob-tg-picker${brutal ? ' ai-ob-tg-picker--brutal' : ''}`}>
            <input
                ref={fileInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                multiple
                className="ai-ob-hidden-file-input"
                onChange={(e) => {
                    handleFilesSelected(e.target.files);
                }}
            />

            <div className="ai-ob-tg-picker__scroll">
                <div
                    className="ai-ob-tg-grid"
                    data-cols="3"
                    role="group"
                    aria-label="عکس‌های پروفایل"
                >
                    {storedPhotos.map((photo) => (
                        <div key={`stored-${photo.id}`} className="ai-ob-tg-card-wrap">
                            <div
                                className="ai-ob-tg-card ai-ob-tg-card--photo ai-ob-tg-card--selected"
                                aria-label="عکس ذخیره‌شده"
                            >
                                <img
                                    src={photo.url}
                                    alt=""
                                    className="ai-ob-tg-card__img"
                                    draggable={false}
                                />
                                <SelectedBadge />
                            </div>
                        </div>
                    ))}

                    {previews.map((preview) => {
                        const selected = isTelegramSelected(preview.index);

                        return (
                            <div key={`tg-${preview.index}`} className="ai-ob-tg-card-wrap">
                                <button
                                    type="button"
                                    className={`ai-ob-tg-card ai-ob-tg-card--photo${selected ? ' ai-ob-tg-card--selected' : ''}`}
                                    disabled={busy}
                                    aria-pressed={selected}
                                    aria-label={selected ? 'لغو انتخاب عکس' : 'انتخاب عکس'}
                                    onClick={() => toggleTelegram(preview)}
                                >
                                    <img
                                        src={preview.preview_data_url}
                                        alt=""
                                        className="ai-ob-tg-card__img"
                                        draggable={false}
                                    />
                                    {selected ? <SelectedBadge /> : null}
                                </button>
                            </div>
                        );
                    })}

                    {localUploads.map((upload) => (
                        <div key={upload.clientId} className="ai-ob-tg-card-wrap">
                            <div className="ai-ob-tg-card ai-ob-tg-card--photo ai-ob-tg-card--selected">
                                <img
                                    src={upload.previewUrl}
                                    alt=""
                                    className="ai-ob-tg-card__img"
                                    draggable={false}
                                />
                                <SelectedBadge />
                            </div>
                            <RemoveButton disabled={busy} onRemove={() => removeUpload(upload.clientId)} />
                        </div>
                    ))}

                    <button
                        type="button"
                        className="ai-ob-tg-card ai-ob-tg-card--add"
                        disabled={busy}
                        onClick={openFilePicker}
                        aria-label="افزودن عکس"
                    >
                        <span className="ai-ob-tg-card__add-icon" aria-hidden="true">+</span>
                        {!brutal ? (
                            <span className="ai-ob-tg-card__add-label">افزودن عکس</span>
                        ) : null}
                    </button>
                </div>
            </div>

            <div className="ai-ob-tg-picker__footer">
                {noFaceDetected ? (
                    <p className="ai-ob-photo-prompt__hint" role="status">
                        {brutal
                            ? 'چهره‌ای پیدا نشد — یه عکس دیگه امتحان کن.'
                            : 'چهره‌ای در عکس پیدا نشد — لطفاً عکس دیگری امتحان کنید.'}
                    </p>
                ) : null}

                {selectionError ? (
                    <p className="ai-ob-photo-prompt__hint ai-ob-photo-prompt__hint--error" role="alert">
                        {selectionError}
                    </p>
                ) : null}

                {!brutal ? (
                    <p className="ai-ob-photo-prompt__hint ai-ob-photo-prompt__hint--muted ai-ob-photo-prompt__hint--count">
                        {galleryTotal.toLocaleString('fa-IR')} از {capacity.toLocaleString('fa-IR')} عکس
                        {remainingSlots > 0
                            ? ` — ${remainingSlots.toLocaleString('fa-IR')} جای خالی باقی مانده`
                            : ''}
                    </p>
                ) : null}

                <div className="ai-ob-photo-prompt__actions">
                    <button
                        type="button"
                        className={brutal ? 'ai-ob-brutal-save' : 'ai-ob-cta ai-ob-cta--inline'}
                        disabled={busy || !canConfirm}
                        onClick={() => void handleConfirm()}
                    >
                        {busy ? <span className="ai-ob-cta__spinner" aria-hidden="true" /> : (brutal ? 'ذخیره' : 'تایید')}
                    </button>

                    {!brutal && onSkip ? (
                        <button
                            type="button"
                            className="ai-ob-link"
                            disabled={busy}
                            onClick={onSkip}
                        >
                            رد کردن این مرحله
                        </button>
                    ) : null}
                </div>
            </div>
        </div>
    );
}
