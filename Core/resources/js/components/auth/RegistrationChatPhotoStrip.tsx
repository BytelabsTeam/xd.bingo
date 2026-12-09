import { useTranslation } from 'react-i18next';
import type { AiOnboardingStatus } from '@/types/api';
import { cn } from '@/lib/utils';

interface RegistrationChatPhotoStripProps {
    photos: AiOnboardingStatus['photos'];
    uploading?: boolean;
    disabled?: boolean;
    onUpload: (file: File) => void;
    onDelete?: (photoId: number) => void;
    onSetPrimary?: (photoId: number) => void;
}

export function RegistrationChatPhotoStrip({
    photos,
    uploading = false,
    disabled = false,
    onUpload,
    onDelete,
    onSetPrimary,
}: RegistrationChatPhotoStripProps) {
    const { t } = useTranslation();

    return (
        <div className="z-10 shrink-0 px-3 pb-2">
            <div className="chat-glass-surface rounded-2xl px-3 py-2 ring-1 ring-white/25 dark:ring-white/10">
                <p className="mb-2 text-xs font-medium text-muted-foreground">{t('onboarding.photosTitle')}</p>
                <div className="flex flex-wrap gap-2">
                    {photos.map((photo) => {
                        const faceFailed = photo.face_detected === false;
                        // Soft-accept: face miss is informational only — do not offer
                        // set-primary (it would 422) or imply the user must replace it.
                        const canSetPrimary = !faceFailed && !photo.is_primary && onSetPrimary;

                        return (
                            <div
                                key={photo.id}
                                className={cn(
                                    'relative h-16 w-16 overflow-hidden rounded-xl border',
                                    faceFailed ? 'border-amber-500/70' : 'border-border/80',
                                )}
                            >
                                <img src={photo.url} alt="" className="h-full w-full object-cover" />
                                {faceFailed && (
                                    <div className="absolute inset-x-0 bottom-0 bg-black/65 py-0.5 text-center text-[9px] leading-tight text-amber-100">
                                        {t('onboarding.photoFaceFailed')}
                                    </div>
                                )}
                                {photo.is_primary && !faceFailed && (
                                    <span className="absolute inset-x-0 bottom-0 bg-black/65 py-0.5 text-center text-[10px] text-white">
                                        {t('onboarding.primary')}
                                    </span>
                                )}
                                {canSetPrimary && (
                                    <button
                                        type="button"
                                        className="absolute inset-x-0 bottom-0 bg-black/65 py-0.5 text-center text-[9px] text-white"
                                        onClick={() => onSetPrimary(photo.id)}
                                    >
                                        {t('onboarding.setPrimary')}
                                    </button>
                                )}
                                {onDelete && photos.length > 1 && (
                                    <button
                                        type="button"
                                        aria-label={t('onboarding.deletePhoto')}
                                        className="absolute right-0.5 top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-black/60 text-xs text-white"
                                        onClick={() => onDelete(photo.id)}
                                    >
                                        ×
                                    </button>
                                )}
                            </div>
                        );
                    })}
                    <label
                        className={cn(
                            'flex h-16 w-16 cursor-pointer items-center justify-center rounded-xl border border-dashed border-border text-lg text-muted-foreground',
                            (disabled || uploading) && 'cursor-not-allowed opacity-50',
                        )}
                    >
                        {uploading ? '…' : '+'}
                        <input
                            type="file"
                            accept="image/*"
                            className="hidden"
                            disabled={disabled || uploading}
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) {
                                    onUpload(file);
                                }
                                e.target.value = '';
                            }}
                        />
                    </label>
                </div>
            </div>
        </div>
    );
}
