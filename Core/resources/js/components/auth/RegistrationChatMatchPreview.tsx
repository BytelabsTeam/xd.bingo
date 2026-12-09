import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { AiOnboardingMatchCandidate } from '@/types/api';
import { cn } from '@/lib/utils';

interface RegistrationChatMatchPreviewProps {
    candidate: AiOnboardingMatchCandidate;
    index: number;
    total: number;
    disabled?: boolean;
    onSubmit: (candidateId: number, liked: boolean, reason: string) => void;
}

export function RegistrationChatMatchPreview({
    candidate,
    index,
    total,
    disabled = false,
    onSubmit,
}: RegistrationChatMatchPreviewProps) {
    const { t } = useTranslation();
    const [liked, setLiked] = useState<boolean | null>(null);
    const [reason, setReason] = useState('');

    // Reset the local reaction whenever a new candidate is shown.
    useEffect(() => {
        setLiked(null);
        setReason('');
    }, [candidate.id]);

    const photoUrl = candidate.avatar_url ?? candidate.photos?.[0]?.url ?? null;
    const selfTags = candidate.tags?.self ?? [];
    const canSubmit = liked !== null && !disabled;

    return (
        <div className="z-10 shrink-0 px-3 pb-2">
            <div className="chat-glass-surface rounded-2xl p-3 ring-1 ring-border/60">
                <div className="mb-2 text-center text-xs text-muted-foreground">
                    {t('onboarding.matchPreview.samplesIntro')} ({index + 1}/{total})
                </div>

                <div className="flex items-center gap-3">
                    <div className="h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-muted">
                        {photoUrl ? (
                            <img src={photoUrl} alt="" className="h-full w-full object-cover" />
                        ) : (
                            <div className="flex h-full w-full items-center justify-center text-2xl text-muted-foreground">
                                {(candidate.display_name ?? '?').slice(0, 1)}
                            </div>
                        )}
                    </div>

                    <div className="min-w-0 flex-1">
                        <div className="flex items-center justify-between gap-2">
                            <span className="truncate font-semibold text-foreground">
                                {candidate.display_name ?? '—'}
                                {candidate.age ? `، ${candidate.age}` : ''}
                            </span>
                        </div>
                        {candidate.city && (
                            <div className="truncate text-xs text-muted-foreground">{candidate.city}</div>
                        )}
                        {selfTags.length > 0 && (
                            <div className="mt-1 flex flex-wrap gap-1">
                                {selfTags.slice(0, 4).map((tag) => (
                                    <span
                                        key={tag.id}
                                        className="rounded-full bg-muted/60 px-2 py-0.5 text-[11px] text-muted-foreground"
                                    >
                                        {tag.localized_name ?? tag.name}
                                    </span>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                <div className="mt-3 flex gap-2">
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() => setLiked(true)}
                        className={cn(
                            'flex-1 rounded-full px-3 py-2 text-sm font-medium ring-1 ring-border/60 transition-all',
                            'hover:bg-muted/40 active:scale-[0.98] disabled:opacity-50',
                            liked === true && 'bg-brand/10 text-brand ring-brand/30',
                        )}
                    >
                        {t('onboarding.matchPreview.like')}
                    </button>
                    <button
                        type="button"
                        disabled={disabled}
                        onClick={() => setLiked(false)}
                        className={cn(
                            'flex-1 rounded-full px-3 py-2 text-sm font-medium ring-1 ring-border/60 transition-all',
                            'hover:bg-muted/40 active:scale-[0.98] disabled:opacity-50',
                            liked === false && 'bg-destructive/10 text-destructive ring-destructive/30',
                        )}
                    >
                        {t('onboarding.matchPreview.dislike')}
                    </button>
                </div>

                {liked !== null && (
                    <div className="mt-2">
                        <textarea
                            value={reason}
                            disabled={disabled}
                            onChange={(event) => setReason(event.target.value)}
                            rows={2}
                            placeholder={t('onboarding.matchPreview.whyPlaceholder')}
                            className="w-full resize-none rounded-xl bg-muted/40 px-3 py-2 text-sm text-foreground ring-1 ring-border/60 focus:outline-none focus:ring-brand/40"
                        />
                        <button
                            type="button"
                            disabled={!canSubmit}
                            onClick={() => onSubmit(candidate.id, liked, reason)}
                            className={cn(
                                'mt-2 w-full rounded-full px-4 py-2.5 text-sm font-semibold text-brand ring-1 ring-brand/20 transition-all',
                                'chat-glass-surface hover:bg-brand/10 active:scale-[0.99] disabled:opacity-50',
                            )}
                        >
                            {t('onboarding.matchPreview.submit')}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
