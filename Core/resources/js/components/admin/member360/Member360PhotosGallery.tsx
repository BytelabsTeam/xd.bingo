import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import type { AdminUserProfilePhoto } from '@/types/admin';
import { cn } from '@/lib/utils';

interface Member360PhotosGalleryProps {
    photos: AdminUserProfilePhoto[];
}

export function Member360PhotosGallery({ photos }: Member360PhotosGalleryProps) {
    const { t } = useTranslation();

    if (photos.length === 0) {
        return (
            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.photos.title')}</h3>
                </CardHeader>
                <CardContent>
                    <p className="text-sm text-muted-foreground">{t('admin.member360.photos.empty')}</p>
                </CardContent>
            </Card>
        );
    }

    const primary = photos.find((p) => p.is_primary) ?? photos[0];

    return (
        <Card>
            <CardHeader>
                <h3 className="font-semibold">{t('admin.member360.photos.title')}</h3>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap gap-3">
                    {photos.map((photo) => (
                        <PhotoThumb key={photo.id} photo={photo} />
                    ))}
                </div>
                {primary?.ai_analysis?.summary && (
                    <div className="rounded-lg bg-muted/50 px-3 py-2 text-sm">
                        <p className="mb-1 font-medium text-muted-foreground">
                            {t('admin.member360.photos.analysisSummary')}
                        </p>
                        <p>{primary.ai_analysis.summary}</p>
                        {primary.ai_analysis.appearance_tags.length > 0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {primary.ai_analysis.appearance_tags
                                    .map((tag) =>
                                        typeof tag === 'string' ? tag : (tag as { name?: string }).name ?? '',
                                    )
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        )}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function PhotoThumb({ photo }: { photo: AdminUserProfilePhoto }) {
    const { t } = useTranslation();
    const faceFailed = photo.face_detected === false;

    return (
        <div
            className={cn(
                'relative h-24 w-24 overflow-hidden rounded-xl border',
                faceFailed ? 'border-destructive/80' : 'border-border/80',
            )}
        >
            <img src={photo.url} alt="" className="h-full w-full object-cover" />
            {photo.analysis_pending && (
                <span className="absolute inset-x-0 top-0 bg-amber-500/90 py-0.5 text-center text-[9px] text-white">
                    {t('admin.member360.photos.analysisPending')}
                </span>
            )}
            {faceFailed && (
                <div className="absolute inset-0 flex items-center justify-center bg-destructive/75 px-1 text-center text-[9px] leading-tight text-white">
                    {t('admin.member360.photos.faceFailed')}
                </div>
            )}
            {photo.is_primary && !faceFailed && (
                <span className="absolute inset-x-0 bottom-0 bg-black/65 py-0.5 text-center text-[10px] text-white">
                    {t('admin.member360.photos.primary')}
                </span>
            )}
        </div>
    );
}
