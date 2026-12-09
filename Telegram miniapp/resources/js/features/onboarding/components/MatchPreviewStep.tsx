import { useEffect, useState } from 'react';
import type { AiOnboardingMatchCandidate, AiOnboardingMatchPreview } from '@/platform/api/types';
import { getDefaultAvatarUrl } from '@/features/stranger/helpers';
import { resolvePrimaryPhotoUrl } from '@/features/stranger/helpers/profilePhotos';

interface MatchPreviewStepProps {
    matchPreview: AiOnboardingMatchPreview;
    sending: boolean;
    onFeedback: (candidateId: number, liked: boolean, reason?: string) => void;
}

const DISLIKE_REASONS = [
    'به دلم نمیشینه',
    'سن مناسب نیست',
    'شخصیت مناسب نیست',
    'علایق مشترک نداریم',
    'مکان مناسب نیست',
];

/** Soft cap so the card stays scannable on small screens. */
const MAX_VISIBLE_TAGS = 8;

function toPersianDigits(value: string | number): string {
    return String(value).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
}

function candidateLocation(candidate: AiOnboardingMatchCandidate): string | null {
    return (
        candidate.city
        || candidate.province
        || candidate.city_name
        || candidate.province_name
        || null
    );
}

export function MatchPreviewStep({ matchPreview, sending, onFeedback }: MatchPreviewStepProps) {
    const [pendingDislike, setPendingDislike] = useState(false);
    const [reasonText, setReasonText] = useState('');
    const [avatarFailed, setAvatarFailed] = useState(false);

    const { candidates, feedback } = matchPreview;
    const currentIndex = feedback?.current_index ?? 0;
    const total = feedback?.total ?? candidates.length;
    const candidate = candidates[currentIndex] as AiOnboardingMatchCandidate | undefined;
    const candidateId = candidate?.id;

    useEffect(() => {
        setAvatarFailed(false);
        setPendingDislike(false);
        setReasonText('');
    }, [candidateId]);

    if (!candidate) {
        return null;
    }

    const current = currentIndex + 1;
    const location = candidateLocation(candidate);
    const name = candidate.display_name?.trim() || 'کاربر';
    const bio = candidate.bio?.trim() || '';
    const tags = (candidate.own_tags ?? [])
        .map((tag) => ({
            id: tag.id,
            name: String(tag.name ?? '').trim(),
        }))
        .filter((tag) => tag.name)
        .slice(0, MAX_VISIBLE_TAGS);
    const avatarSrc = avatarFailed
        ? getDefaultAvatarUrl(candidate.gender)
        : resolvePrimaryPhotoUrl(candidate);
    const canSendCustomReason = reasonText.trim().length > 0;

    function handleLike() {
        if (sending) return;
        onFeedback(candidate!.id, true);
        setPendingDislike(false);
        setReasonText('');
    }

    function handleDislike() {
        if (sending) return;
        setPendingDislike(true);
    }

    function handleSubmitReason(reason: string) {
        if (sending) return;
        onFeedback(candidate!.id, false, reason.trim() || undefined);
        setPendingDislike(false);
        setReasonText('');
    }

    function handleCustomReason() {
        if (!canSendCustomReason) return;
        handleSubmitReason(reasonText);
    }

    return (
        <div className={`mp-step mp-step--brutal${pendingDislike ? ' mp-step--reason' : ''}`} dir="rtl">
            <div className="mp-sheet-handle" aria-hidden="true">
                <span className="mp-sheet-handle__bar" />
            </div>

            <div className="mp-step__body">
                <div className="mp-counter">
                    <span className="mp-counter__label">یه نمونه که بهت می‌خوره</span>
                    <span className="mp-counter__badge">
                        {toPersianDigits(current)} از {toPersianDigits(total)}
                    </span>
                </div>

                <article className="mp-card">
                    <div className="mp-card__media">
                        {/* Soft fill so letterbox never looks empty; sharp photo stays fully visible. */}
                        <img
                            src={avatarSrc}
                            alt=""
                            className="mp-card__media-blur"
                            draggable={false}
                            aria-hidden="true"
                        />
                        <img
                            src={avatarSrc}
                            alt={name}
                            className="mp-card__media-img"
                            draggable={false}
                            onError={() => setAvatarFailed(true)}
                        />

                        <div className="mp-card__media-fade" aria-hidden="true" />

                        <div className="mp-card__identity">
                            <h3 className="mp-card__name">{name}</h3>
                            <div className="mp-card__meta">
                                {candidate.age != null ? (
                                    <span className="mp-card__meta-item mp-card__meta-item--age">
                                        {toPersianDigits(candidate.age)} ساله
                                    </span>
                                ) : null}
                                {location ? (
                                    <span className="mp-card__meta-item mp-card__meta-item--loc">
                                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                            <path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z" />
                                            <circle cx="12" cy="10" r="2.5" />
                                        </svg>
                                        {location}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                    </div>

                    {(bio || tags.length > 0) ? (
                        <div className="mp-card__body">
                            {bio ? (
                                <p className="mp-card__bio">{bio}</p>
                            ) : null}
                            {tags.length > 0 ? (
                                <div className="mp-card__tags">
                                    {tags.map((tag) => (
                                        <span key={tag.id || tag.name} className="mp-card__tag">
                                            {tag.name}
                                        </span>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    ) : null}
                </article>
            </div>

            <div className="mp-step__dock">
                {!pendingDislike ? (
                    <div className="mp-actions">
                        <button
                            type="button"
                            className="mp-btn mp-btn--dislike"
                            onClick={handleDislike}
                            disabled={sending}
                        >
                            رد
                        </button>
                        <button
                            type="button"
                            className="mp-btn mp-btn--like"
                            onClick={handleLike}
                            disabled={sending}
                        >
                            آره
                        </button>
                    </div>
                ) : (
                    <div className="mp-reason-panel">
                        <div className="mp-reason-panel__head">
                            <button
                                type="button"
                                className="mp-reason-panel__back"
                                onClick={() => setPendingDislike(false)}
                                disabled={sending}
                            >
                                برگشت
                            </button>
                            <p className="mp-reason-panel__prompt">چرا ردش کردی؟</p>
                        </div>

                        <div className="mp-reason-panel__compose">
                            <div className="mp-reason-panel__chips" role="group" aria-label="دلایل رد">
                                {DISLIKE_REASONS.map((reason) => (
                                    <button
                                        key={reason}
                                        type="button"
                                        className="mp-reason-chip"
                                        onClick={() => handleSubmitReason(reason)}
                                        disabled={sending}
                                    >
                                        {reason}
                                    </button>
                                ))}
                            </div>

                            <div className="mp-reason-panel__custom">
                                <input
                                    type="text"
                                    className="mp-reason-panel__input"
                                    placeholder="خودت بنویس..."
                                    value={reasonText}
                                    onChange={(e) => setReasonText(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') handleCustomReason();
                                    }}
                                    dir="rtl"
                                    disabled={sending}
                                    maxLength={500}
                                    aria-label="دلیل دلخواه"
                                />
                                <button
                                    type="button"
                                    className="mp-reason-panel__send"
                                    onClick={handleCustomReason}
                                    disabled={sending || !canSendCustomReason}
                                    aria-label="ارسال دلیل"
                                >
                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}
