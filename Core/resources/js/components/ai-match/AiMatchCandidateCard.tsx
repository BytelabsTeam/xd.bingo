import { Lock, MapPin } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent } from '@/components/ui/card';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { cn } from '@/lib/utils';
import type { AiMatchListItem } from '@/types/api';

interface AiMatchCandidateCardProps {
    item: AiMatchListItem;
    onSelect: (id: number) => void;
}

export function AiMatchCandidateCard({ item, onSelect }: AiMatchCandidateCardProps) {
    const { t } = useTranslation();
    const isVerified = isVerifiedMember(item.verification_status);
    const meta = item.ai_match;
    const photoUrl = item.avatar_url ?? item.photos?.[0]?.url ?? null;
    const isPhotoLocked = meta != null && !meta.photo_visible && !meta.unlocked;
    const showPhoto = Boolean(photoUrl);
    const location = item.city ?? item.province ?? null;
    const ownTags = item.own_tags ?? [];

    return (
        <button type="button" onClick={() => onSelect(item.id)} className="w-full text-start">
            <Card className="transition-shadow hover:shadow-md">
                <CardContent className="flex gap-4 p-4">
                    <div className="relative h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-muted">
                        {showPhoto && photoUrl ? (
                            <>
                                <img
                                    src={photoUrl}
                                    alt=""
                                    className={cn(
                                        'h-full w-full object-cover',
                                        isPhotoLocked && 'scale-110 blur-md',
                                    )}
                                />
                                {isPhotoLocked && (
                                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-black/20 text-white">
                                        <Lock className="h-5 w-5" />
                                        <span className="text-[10px] font-medium">{t('aiMatch.photoLocked')}</span>
                                    </div>
                                )}
                            </>
                        ) : (
                            <div className="flex h-full w-full flex-col items-center justify-center gap-1 text-muted-foreground">
                                <Lock className="h-5 w-5" />
                                <span className="text-[10px] font-medium">{t('aiMatch.photoLocked')}</span>
                            </div>
                        )}
                        {meta?.photo_visible && !meta?.unlocked && (
                            <span className="absolute bottom-0 start-0 end-0 bg-brand/90 py-0.5 text-center text-[9px] font-semibold text-brand-foreground">
                                {t('aiMatch.freePhoto')}
                            </span>
                        )}
                    </div>

                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <UserDisplayName verified={isVerified} className="font-semibold">
                                {item.display_name ?? t('discover.anonymousName')}
                            </UserDisplayName>
                            {meta != null && (
                                <span className="shrink-0 rounded-full bg-brand/10 px-2 py-0.5 text-xs font-semibold text-brand">
                                    {t('aiMatch.matchScore', { score: meta.match_score })}
                                </span>
                            )}
                        </div>

                        <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            {meta != null && (
                                <span className="rounded-full bg-muted px-2 py-0.5">
                                    {t('aiMatch.rank', { rank: meta.rank })}
                                </span>
                            )}
                            {item.age != null && <span>{t('discover.age', { age: item.age })}</span>}
                            {location && (
                                <span className="inline-flex items-center gap-1">
                                    <MapPin className="h-3.5 w-3.5" />
                                    {location}
                                </span>
                            )}
                        </div>

                        {ownTags.length > 0 && (
                            <div className="mt-2 flex flex-wrap gap-1">
                                {ownTags.slice(0, 4).map((tag) => (
                                    <span
                                        key={tag.id}
                                        className={cn(
                                            'rounded-full bg-muted/60 px-2 py-0.5 text-[11px] text-muted-foreground',
                                        )}
                                    >
                                        {tag.name}
                                    </span>
                                ))}
                            </div>
                        )}

                        {item.bio && (
                            <p className="mt-2 line-clamp-2 text-sm text-muted-foreground">{item.bio}</p>
                        )}
                    </div>
                </CardContent>
            </Card>
        </button>
    );
}
