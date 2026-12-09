import { useEffect, useRef, useState, useCallback } from 'react';
import { apiPost } from '@/platform/api/client';
import { IconSparkles } from '@/components/ui/AppIcon';
import { EmptyState } from '@/components/ui/EmptyState';
import { AI_MATCH_API } from '@/platform/api/endpoints';
import { openAiMatchProfile } from '@/features/stranger/controllers/profileController';
import {
    AI_MATCH_INTRO_SEEN_KEY,
    canOpenAiMatchWithoutUnlock,
    fetchAiMatchListUntilReady,
    fetchAiMatchMeta,
    getPrehydratedAiMatchList,
    hasAiMatchUnlockChanges,
    rememberAiMatchList,
    reconcileAiMatchList,
    refreshAiMatchListCache,
    resolveUnlockBalance,
    subscribeAiMatchList,
    type AiMatchItem,
    type AiMatchListResponse,
    type AiMatchUnlockResponse,
} from '@/features/stranger/api/aiMatchApi';
import {
    getListCache,
    LIST_CACHE_NS,
    patchListCache,
    putListCache,
} from '@/platform/lib/listCache';
import { logDebug } from '@/platform/debug/debugLog';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../state/strangerStore';
import { getDefaultAvatarUrl } from '../helpers';
import { hasMemberPhoto, resolvePrimaryPhotoUrl } from '../helpers/profilePhotos';

const INTRO_SEEN_KEY = AI_MATCH_INTRO_SEEN_KEY;

// ── Helpers ──────────────────────────────────────────────────────────────────

function formatCountdown(ms: number): string {
    if (ms <= 0) return '۰۰:۰۰:۰۰';
    const totalSecs = Math.floor(ms / 1000);
    const h = Math.floor(totalSecs / 3600);
    const m = Math.floor((totalSecs % 3600) / 60);
    const s = totalSecs % 60;
    return [h, m, s].map((v) => String(v).padStart(2, '0')).join(':');
}

function toPersianDigits(text: string | number): string {
    return String(text).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
}

// ── Icons ────────────────────────────────────────────────────────────────────

function HeartTrioIcon() {
    return (
        <svg
            viewBox="0 0 120 60"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            className="ai-matches-intro__hearts"
            aria-hidden="true"
        >
            <path
                d="M20 30 C20 24 14 20 10 24 C6 28 10 36 20 44 C30 36 34 28 30 24 C26 20 20 24 20 30Z"
                stroke="#C9A84C"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
                fill="none"
            />
            <path
                d="M60 34 C60 27 53 23 49 27 C45 31 49 40 60 49 C71 40 75 31 71 27 C67 23 60 27 60 34Z"
                stroke="#C9A84C"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
                fill="none"
            />
            <path
                d="M100 30 C100 24 94 20 90 24 C86 28 90 36 100 44 C110 36 114 28 110 24 C106 20 100 24 100 30Z"
                stroke="#C9A84C"
                strokeWidth="2.5"
                strokeLinecap="round"
                strokeLinejoin="round"
                fill="none"
            />
        </svg>
    );
}

function ClockIcon() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true" width="18" height="18">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 3" />
        </svg>
    );
}

function SparklesIconSmall() {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" width="20" height="20">
            <path d="M12 2l1.4 4.3L17.7 8 13.4 9.4 12 13.7 10.6 9.4 6.3 8l4.3-1.7L12 2zm6 10l.9 2.7L21.7 15l-2.8 1.1L18 19l-1.1-2.9-2.8-1.1 2.8-1.1L18 12zm-12 0l.9 2.7L9.7 15l-2.8 1.1L6 19l-1.1-2.9-2.8-1.1 2.8-1.1L6 12z" />
        </svg>
    );
}

function VerifiedIcon() {
    return (
        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true" width="14" height="14">
            <circle cx="10" cy="10" r="9" fill="#3B82F6" />
            <path d="M6 10l3 3 5-5" stroke="#fff" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

function PinIcon() {
    return (
        <svg viewBox="0 0 16 16" fill="none" aria-hidden="true" width="11" height="11" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
            <path d="M8 1.5A4 4 0 0 1 12 5.5c0 3-4 9-4 9S4 8.5 4 5.5a4 4 0 0 1 4-4z" />
            <circle cx="8" cy="5.5" r="1.5" fill="currentColor" stroke="none" />
        </svg>
    );
}

function UnlockIcon() {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" width="18" height="18">
            <rect x="3" y="11" width="18" height="11" rx="2" />
            <path d="M7 11V7a5 5 0 0 1 9.9-1" />
        </svg>
    );
}

// ── Sub-components ───────────────────────────────────────────────────────────

function AiMatchesIntro({ onContinue }: { onContinue: () => void }) {
    return (
        <div className="ai-matches-intro">
            <div className="ai-matches-intro__cards-peek" aria-hidden="true">
                <div className="ai-matches-intro__card-left" />
                <div className="ai-matches-intro__card-center" />
                <div className="ai-matches-intro__card-right" />
            </div>
            <div className="ai-matches-intro__content">
                <HeartTrioIcon />
                <h2 className="ai-matches-intro__title">۵ پروفایل توسط هوش مصنوعی برای شما انتخاب شد</h2>
                <p className="ai-matches-intro__subtitle">یکی از آن‌ها می‌تواند مناسب شما باشد</p>
            </div>
            <button
                type="button"
                className="btn btn-block ai-matches-intro__btn"
                style={{ marginTop: 'auto' }}
                onClick={onContinue}
            >
                ادامه
            </button>
        </div>
    );
}

function rankLabel(rank: number): string {
    return rank === 1 ? '#۱' : `#${toPersianDigits(rank)}`;
}

function AiMatchCardBody({ item, locked = false }: { item: AiMatchItem; locked?: boolean }) {
    const isVerified = item.verification_status === 'Verified';
    const locationParts = [item.city, item.province].filter(Boolean);
    const location = locationParts.join('، ');

    const metaAndBio = (
        <>
            {(item.age !== null || location) && (
                <span className="ai-match-card__meta">
                    {location && (
                        <span className="ai-match-card__meta-loc">
                            <PinIcon />
                            {location}
                        </span>
                    )}
                    {item.age !== null && location && <span>·</span>}
                    {item.age !== null && <span>{toPersianDigits(item.age)} سال</span>}
                </span>
            )}
            <p className="ai-match-card__note" title={locked ? undefined : (item.bio?.trim() || undefined)}>
                {item.bio?.trim() || '\u00A0'}
            </p>
        </>
    );

    return (
        <>
            <div className="ai-match-card__name-row">
                <span className={`ai-match-card__name${locked ? ' ai-match-card__details--locked' : ''}`}>
                    {item.display_name}
                    {isVerified && (
                        <span className="ai-match-card__verified" title="تأیید شده">
                            <VerifiedIcon />
                        </span>
                    )}
                </span>
                <span className="ai-match-card__rank">{rankLabel(item.ai_match.rank)}</span>
            </div>
            {locked ? (
                <div className="ai-match-card__details ai-match-card__details--locked">
                    {metaAndBio}
                </div>
            ) : (
                metaAndBio
            )}
        </>
    );
}

function AiMatchCardAvatar({ item, showFreeBadge = false }: {
    item: AiMatchItem;
    showFreeBadge?: boolean;
}) {
    const realPhotoUrl = hasMemberPhoto(item) ? resolvePrimaryPhotoUrl(item) : null;

    return (
        <div className="ai-match-card__avatar">
            <img
                src={realPhotoUrl || getDefaultAvatarUrl(item.gender)}
                alt={item.display_name}
                loading="lazy"
                onError={(event) => {
                    event.currentTarget.onerror = null;
                    event.currentTarget.src = getDefaultAvatarUrl(item.gender);
                }}
            />
            {showFreeBadge ? (
                <span className="ai-match-card__free-badge">رایگان</span>
            ) : null}
        </div>
    );
}

function UnlockProfileButton({
    unlockCost,
    onUnlock,
    unlocking,
}: {
    unlockCost: number;
    onUnlock: () => void;
    unlocking: boolean;
}) {
    return (
        <button
            type="button"
            className="ai-match-card__unlock-btn"
            onClick={onUnlock}
            disabled={unlocking}
            aria-busy={unlocking}
        >
            {unlocking ? (
                <span className="ai-match-card__unlock-btn-label">در حال باز کردن…</span>
            ) : (
                <>
                    <UnlockIcon />
                    <span className="ai-match-card__unlock-btn-label">مشاهده پروفایل</span>
                </>
            )}
        </button>
    );
}

function UnlockedMatchCard({ item, onOpenProfile }: { item: AiMatchItem; onOpenProfile: (id: number) => void }) {
    const showFreeBadge = item.ai_match.photo_visible && !item.ai_match.unlocked;

    return (
        <div className="ai-match-card ai-match-card--unlocked" onClick={() => onOpenProfile(item.id)} role="button">
            <div className="ai-match-card__body">
                <AiMatchCardBody item={item} />
            </div>
            <AiMatchCardAvatar item={item} showFreeBadge={showFreeBadge} />
        </div>
    );
}

function LockedMatchCard({
    item,
    unlockCost,
    onUnlock,
    unlocking,
}: {
    item: AiMatchItem;
    unlockCost: number;
    onUnlock: (id: number) => void;
    unlocking: boolean;
}) {
    return (
        <div className="ai-match-card ai-match-card--locked">
            <div className="ai-match-card__body">
                <AiMatchCardBody item={item} locked />
                <UnlockProfileButton
                    unlockCost={unlockCost}
                    onUnlock={() => onUnlock(item.id)}
                    unlocking={unlocking}
                />
            </div>
            <AiMatchCardAvatar item={item} />
        </div>
    );
}

function AiMatchesList({
    data,
    countdown,
    unlockCost,
    onUnlock,
    unlockingId,
    onOpenProfile,
    onRefresh,
    refreshing = false,
}: {
    data: AiMatchListResponse;
    countdown: string;
    unlockCost: number;
    onUnlock: (id: number) => void;
    unlockingId: number | null;
    onOpenProfile: (id: number) => void;
    onRefresh: () => void;
    refreshing?: boolean;
}) {
    const { items } = data;

    if (items.length === 0) {
        return (
            <EmptyState
                id="ai-matches-empty"
                className="empty-state--fill"
                icon={<IconSparkles />}
                title="هنوز مچی برات پیدا نکردیم"
                description="هوش مصنوعی داره بین کاربرها می‌گرده تا کسایی رو که واقعاً به شخصیت تو می‌خورن پیدا کنه. کمی طول می‌کشه — به‌زودی این‌جا پر می‌شه."
                action={{ label: 'بررسی دوباره', onClick: onRefresh }}
            />
        );
    }

    return (
        <div className="ai-matches-list">
            {refreshing ? (
                <p className="ai-matches-refreshing" role="status" aria-live="polite">
                    در حال به‌روزرسانی…
                </p>
            ) : null}

            <div className="ai-matches-notice">
                <span className="ai-matches-notice__icon"><SparklesIconSmall /></span>
                <span className="ai-matches-notice__text">
                    هوش مصنوعی بر اساس شناختی که از شما و کاربرا داره هر روز {toPersianDigits(items.length)} نفر رو که میتونن دوستای خوبی برای تو باشن رو انتخاب میکنه.
                </span>
                <span className="ai-matches-notice__timer">
                    <ClockIcon />
                    <span className="ai-matches-notice__timer-value" dir="ltr">{countdown}</span>
                </span>
            </div>

            <div className="ai-matches-items">
                {items.map((item) =>
                    canOpenAiMatchWithoutUnlock(item.ai_match) ? (
                        <UnlockedMatchCard key={item.id} item={item} onOpenProfile={onOpenProfile} />
                    ) : (
                        <LockedMatchCard
                            key={item.id}
                            item={item}
                            unlockCost={unlockCost}
                            onUnlock={onUnlock}
                            unlocking={unlockingId === item.id}
                        />
                    )
                )}
            </div>
        </div>
    );
}

function LoadingSkeleton({ message }: { message?: string }) {
    return (
        <div className="ai-matches-list">
            {message ? (
                <p className="ai-matches-generating" role="status">
                    {message}
                </p>
            ) : null}
            <div className="ai-matches-notice ai-matches-notice--skeleton" aria-hidden="true" />
            {[1, 2, 3, 4, 5].map((i) => (
                <div key={i} className="ai-match-card ai-match-card--skeleton" aria-hidden="true">
                    <div className="ai-match-card__body">
                        <div className="skeleton-line skeleton-line--short" />
                        <div className="skeleton-line" />
                        <div className="skeleton-line skeleton-line--medium" />
                    </div>
                    <div className="ai-match-card__avatar ai-match-card__avatar--skeleton" />
                </div>
            ))}
        </div>
    );
}

function ErrorState({ onRetry }: { onRetry: () => void }) {
    return (
        <div className="ai-matches-error">
            <p>بارگذاری ناموفق بود. لطفاً دوباره تلاش کنید.</p>
            <button type="button" className="btn" onClick={onRetry}>
                تلاش مجدد
            </button>
        </div>
    );
}

// ── Main component ───────────────────────────────────────────────────────────

export function SparklesScreen() {
    const [showIntro, setShowIntro] = useState(() => !localStorage.getItem(INTRO_SEEN_KEY));
    const [data, setData] = useState<AiMatchListResponse | null>(() => getPrehydratedAiMatchList());
    const [loading, setLoading] = useState(() => !getPrehydratedAiMatchList());
    const [generating, setGenerating] = useState(false);
    const [refreshing, setRefreshing] = useState(() => Boolean(getPrehydratedAiMatchList()));
    const [error, setError] = useState(false);
    const [countdown, setCountdown] = useState('');
    const [unlockingId, setUnlockingId] = useState<number | null>(null);
    const [unlockCost, setUnlockCost] = useState(
        () => getPrehydratedAiMatchList()?.unlock_profile_coins ?? 0,
    );

    const expiresAtRef = useRef<number>((() => {
        const initial = getPrehydratedAiMatchList();
        return initial ? new Date(initial.expires_at).getTime() : 0;
    })());
    const fetchGenerationRef = useRef(0);
    const periodRefreshTriggeredRef = useRef(false);

    const persistList = useCallback(async (list: AiMatchListResponse) => {
        const viewerId = getTelegramViewerId();
        if (!viewerId || !list.expires_at) {
            return;
        }

        await putListCache(viewerId, LIST_CACHE_NS.aiMatch, list, list.expires_at);
        rememberAiMatchList(list);
    }, []);

    const refreshMeta = useCallback(async () => {
        try {
            const meta = await fetchAiMatchMeta();
            setUnlockCost(meta.unlock_profile_coins);
            const ends = new Date(meta.expires_at).getTime();
            if (Number.isFinite(ends)) {
                expiresAtRef.current = ends;
                if (ends > Date.now()) {
                    periodRefreshTriggeredRef.current = false;
                }
            }
        } catch (err) {
            logDebug('warn', 'ai-match', 'AI Match meta fetch failed', {
                error: err instanceof Error ? err.message : String(err),
            });
        }
    }, []);

    const fetchList = useCallback(async () => {
        if (!requirePrimaryFaceReady()) {
            return;
        }
        const generation = fetchGenerationRef.current + 1;
        fetchGenerationRef.current = generation;

        const viewerId = getTelegramViewerId();
        const prehydrated = getPrehydratedAiMatchList();
        const cached = prehydrated
            ?? (viewerId
                ? await getListCache<AiMatchListResponse>(viewerId, LIST_CACHE_NS.aiMatch)
                : null);

        const hasCache = Boolean(cached);
        if (cached) {
            setData(cached);
            setUnlockCost(cached.unlock_profile_coins);
            expiresAtRef.current = new Date(cached.expires_at).getTime();
            setError(false);
            logDebug('info', 'cache', 'AI Match list cache hit', {
                viewerId,
                itemsCount: cached.items?.length ?? 0,
                expires_at: cached.expires_at,
            });
        } else {
            logDebug('info', 'cache', 'AI Match list cache miss', { viewerId });
        }

        setLoading(!hasCache);
        setGenerating(false);
        setRefreshing(hasCache);
        setError(false);

        void refreshMeta();

        try {
            const result = await fetchAiMatchListUntilReady(() => {
                if (fetchGenerationRef.current !== generation) {
                    return;
                }
                if (!hasCache) {
                    setGenerating(true);
                    setLoading(false);
                }
            });

            const reconciled = reconcileAiMatchList(cached, result);

            if (fetchGenerationRef.current !== generation) {
                return;
            }

            setData(reconciled);
            setUnlockCost(reconciled.unlock_profile_coins);
            expiresAtRef.current = new Date(reconciled.expires_at).getTime();
            if (expiresAtRef.current > Date.now()) {
                periodRefreshTriggeredRef.current = false;
            }
            await persistList(reconciled);
            logDebug('info', 'ai-match', 'AI Match list fetched', {
                itemsCount: reconciled.items?.length ?? 0,
                expires_at: reconciled.expires_at,
                unlockChanges: hasAiMatchUnlockChanges(cached, reconciled),
            });
        } catch (err) {
            if (fetchGenerationRef.current !== generation) {
                return;
            }
            logDebug('error', 'ai-match', 'AI Match list fetch failed', {
                hadCache: hasCache,
                error: err instanceof Error ? err.message : String(err),
            });
            if (!hasCache) {
                setError(true);
            }
        } finally {
            if (fetchGenerationRef.current === generation) {
                setLoading(false);
                setGenerating(false);
                setRefreshing(false);
            }
        }
    }, [persistList, refreshMeta]);

    useEffect(() => {
        if (showIntro) {
            return undefined;
        }

        return subscribeAiMatchList((list) => {
            setData(list);
            setUnlockCost(list.unlock_profile_coins);
            expiresAtRef.current = new Date(list.expires_at).getTime();
            if (expiresAtRef.current > Date.now()) {
                periodRefreshTriggeredRef.current = false;
            }
        });
    }, [showIntro]);

    // Fetch once intro is dismissed
    useEffect(() => {
        if (!showIntro) {
            fetchList();
        }
    }, [showIntro, fetchList]);

    // Countdown ticker; refetch once when the period ends
    useEffect(() => {
        if (showIntro || !data) return undefined;

        const tick = () => {
            const remaining = expiresAtRef.current - Date.now();
            setCountdown(formatCountdown(remaining));
            if (remaining <= 0 && !periodRefreshTriggeredRef.current) {
                periodRefreshTriggeredRef.current = true;
                void fetchList();
            }
        };

        tick();
        const id = setInterval(tick, 1000);
        return () => clearInterval(id);
    }, [showIntro, data, fetchList]);

    const handleContinue = () => {
        localStorage.setItem(INTRO_SEEN_KEY, '1');
        setShowIntro(false);
    };

    const handleOpenProfile = useCallback((userId: number) => {
        const item = data?.items.find((row) => row.id === userId);
        openAiMatchProfile(userId, item).catch(() => {
            useStrangerStore.getState().showToast('خطا در بارگذاری پروفایل', 'error');
        });
    }, [data?.items]);

    const handleUnlock = useCallback(async (candidateId: number) => {
        if (unlockingId !== null) return;

        setUnlockingId(candidateId);
        try {
            const result = await apiPost<AiMatchUnlockResponse>(
                '/unlock',
                { candidate_user_id: candidateId },
                AI_MATCH_API,
            );
            let patched: AiMatchListResponse | null = null;
            setData((prev) => {
                if (!prev) return prev;
                patched = {
                    ...prev,
                    items: prev.items.map((item) =>
                        item.id === candidateId ? result.profile : item
                    ),
                };
                return patched;
            });
            if (patched) {
                rememberAiMatchList(patched);
            }

            const viewerId = getTelegramViewerId();
            if (viewerId) {
                await patchListCache<AiMatchListResponse>(viewerId, LIST_CACHE_NS.aiMatch, (prev) => ({
                    ...prev,
                    items: prev.items.map((item) =>
                        item.id === candidateId ? result.profile : item
                    ),
                }));
            }

            const balance = resolveUnlockBalance(result);
            if (balance !== undefined) {
            }

            void refreshMeta();
            void refreshAiMatchListCache();
        } catch (err) {
            const message = err instanceof Error ? err.message : 'باز کردن پروفایل ناموفق بود.';
            useStrangerStore.getState().showToast(message, 'error');
        } finally {
            setUnlockingId(null);
        }
    }, [unlockingId, refreshMeta]);

    return (
        <section id="screen-sparkles" className="screen active">
            {showIntro ? (
                <AiMatchesIntro onContinue={handleContinue} />
            ) : loading || generating ? (
                <LoadingSkeleton message={generating ? 'در حال پیدا کردن مچ‌ها…' : undefined} />
            ) : error ? (
                <ErrorState onRetry={fetchList} />
            ) : data ? (
                <AiMatchesList
                    data={data}
                    countdown={countdown}
                    unlockCost={unlockCost}
                    onUnlock={handleUnlock}
                    unlockingId={unlockingId}
                    onOpenProfile={handleOpenProfile}
                    onRefresh={fetchList}
                    refreshing={refreshing}
                />
            ) : null}
        </section>
    );
}
