import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { IconHeart } from '@/components/ui/AppIcon';
import { getDefaultAvatarUrl } from '@/features/stranger/helpers';
import {
    closeUnlockLikeConfirm,
    confirmUnlockLike,
    handleLikeCardTap,
    loadLikesReceived,
} from '@/features/stranger/controllers/likesController';
import {
    closeUnlockProfileViewConfirm,
    confirmUnlockProfileView,
    handleProfileViewCardTap,
    loadProfileViewsReceived,
    setLikesInboxTabAndLoad,
} from '@/features/stranger/controllers/profileViewsController';
import type { LikeReceivedItem } from '@/features/stranger/api/likesApi';
import type { ProfileViewReceivedItem } from '@/features/stranger/api/profileViewsApi';
import { useStrangerStore, type LikesInboxTab } from '@/features/stranger/state/strangerStore';

function LockIcon({ size = 36 }: { size?: number }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            width={size}
            height={size}
        >
            <rect x="4.5" y="10.5" width="15" height="11" rx="2.5" />
            <path d="M8 10.5V7.2a4 4 0 0 1 8 0v3.3" />
            <circle cx="12" cy="15.5" r="1.15" fill="currentColor" stroke="none" />
        </svg>
    );
}

function EyeIcon({ size = 22 }: { size?: number }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            width={size}
            height={size}
        >
            <path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" />
            <circle cx="12" cy="12" r="2.75" />
        </svg>
    );
}

function LikeCard({ item, busy }: { item: LikeReceivedItem; busy: boolean }) {
    const unlocked = item.unlocked;
    const name = item.profile.display_name || 'ناشناس';
    const realAvatar = (item.profile.avatar_url || '').trim();
    const avatar = realAvatar || getDefaultAvatarUrl(item.profile.gender);

    if (!unlocked) {
        return (
            <button
                type="button"
                className={`lk-brutal__card lk-brutal__card--locked${busy ? ' is-busy' : ''}`}
                onClick={() => handleLikeCardTap(item)}
                disabled={busy}
                aria-label="ببین کی ازت خوشش اومده"
            >
                <span className="lk-brutal__media" aria-hidden="true">
                    {realAvatar ? (
                        <img
                            src={realAvatar}
                            alt=""
                            className="lk-brutal__photo lk-brutal__photo--blurred"
                            draggable={false}
                        />
                    ) : (
                        <span className="lk-brutal__photo lk-brutal__photo--fallback" />
                    )}
                </span>
                <span className="lk-brutal__card-foot">
                    <span className="lk-brutal__card-cta">ببین کیه</span>
                </span>
            </button>
        );
    }

    return (
        <button
            type="button"
            className={`lk-brutal__card lk-brutal__card--open${busy ? ' is-busy' : ''}`}
            onClick={() => handleLikeCardTap(item)}
            disabled={busy}
            aria-label={name}
        >
            <span className="lk-brutal__media">
                <img
                    src={avatar}
                    alt=""
                    className="lk-brutal__photo"
                    draggable={false}
                />
                <span className="lk-brutal__info">
                    <span className="lk-brutal__name">{name}</span>
                </span>
            </span>
        </button>
    );
}

function ProfileViewCard({ item, busy }: { item: ProfileViewReceivedItem; busy: boolean }) {
    const unlocked = item.unlocked;
    const name = item.profile.display_name || 'ناشناس';
    const realAvatar = (item.profile.avatar_url || '').trim();
    const avatar = realAvatar || getDefaultAvatarUrl(item.profile.gender);

    if (!unlocked) {
        return (
            <button
                type="button"
                className={`lk-brutal__card lk-brutal__card--locked${busy ? ' is-busy' : ''}`}
                onClick={() => handleProfileViewCardTap(item)}
                disabled={busy}
                aria-label="ببین کی پروفایلت رو دیده"
            >
                <span className="lk-brutal__media" aria-hidden="true">
                    {realAvatar ? (
                        <img
                            src={realAvatar}
                            alt=""
                            className="lk-brutal__photo lk-brutal__photo--blurred"
                            draggable={false}
                        />
                    ) : (
                        <span className="lk-brutal__photo lk-brutal__photo--fallback" />
                    )}
                </span>
                <span className="lk-brutal__card-foot">
                    <span className="lk-brutal__card-cta">ببین کیه</span>
                </span>
            </button>
        );
    }

    return (
        <button
            type="button"
            className={`lk-brutal__card lk-brutal__card--open${busy ? ' is-busy' : ''}`}
            onClick={() => handleProfileViewCardTap(item)}
            disabled={busy}
            aria-label={name}
        >
            <span className="lk-brutal__media">
                <img
                    src={avatar}
                    alt=""
                    className="lk-brutal__photo"
                    draggable={false}
                />
                <span className="lk-brutal__info">
                    <span className="lk-brutal__name">{name}</span>
                </span>
            </span>
        </button>
    );
}

function LikesInboxTabs({
    tab,
    showViews,
    onChange,
}: {
    tab: LikesInboxTab;
    showViews: boolean;
    onChange: (next: LikesInboxTab) => void;
}) {
    if (!showViews) {
        return null;
    }

    return (
        <div className="lk-brutal__tabs" role="tablist" aria-label="لایک‌ها و بازدیدها">
            <button
                type="button"
                role="tab"
                aria-selected={tab === 'likes'}
                className={`lk-brutal__tab${tab === 'likes' ? ' lk-brutal__tab--active' : ''}`}
                onClick={() => onChange('likes')}
            >
                لایک‌ها
            </button>
            <button
                type="button"
                role="tab"
                aria-selected={tab === 'views'}
                className={`lk-brutal__tab${tab === 'views' ? ' lk-brutal__tab--active' : ''}`}
                onClick={() => onChange('views')}
            >
                بازدیدها
            </button>
        </div>
    );
}

function LikesPanel() {
    const items = useStrangerStore((s) => s.likesList);
    const loading = useStrangerStore((s) => s.likesListLoading);
    const likesReceivedCount = useStrangerStore((s) => s.likesReceivedCount);
    const busyId = useStrangerStore((s) => s.likeUnlockBusyId);

    useEffect(() => {
        void loadLikesReceived();
    }, []);

    const showSkeletons = loading && items.length === 0 && likesReceivedCount > 0;
    const showEmpty = items.length === 0 && !showSkeletons;

    return (
        <>
            <p className="lk-brutal__lede">کسایی که لایکت کردن</p>

            {showSkeletons ? (
                <div className="lk-brutal__grid" aria-busy="true">
                    {[0, 1, 2, 3].map((i) => (
                        <div key={i} className="lk-brutal__card lk-brutal__card--skeleton" />
                    ))}
                </div>
            ) : null}

            {showEmpty ? (
                <div id="likes-empty" className="lk-brutal__empty lk-brutal__empty--soft">
                    <div className="lk-empty-heart" aria-hidden="true">
                        <span className="lk-empty-heart__orbit lk-empty-heart__orbit--a" />
                        <span className="lk-empty-heart__orbit lk-empty-heart__orbit--b" />
                        <span className="lk-empty-heart__spark lk-empty-heart__spark--1" />
                        <span className="lk-empty-heart__spark lk-empty-heart__spark--2" />
                        <span className="lk-empty-heart__spark lk-empty-heart__spark--3" />
                        <span className="lk-empty-heart__core">
                            <IconHeart filled width={34} height={34} />
                        </span>
                    </div>
                    <p className="lk-brutal__empty-title">هنوز کسی لایکت نکرده</p>
                    <p className="lk-brutal__empty-desc">به‌زودی اینجا می‌بینی کی ازت خوشش اومده</p>
                </div>
            ) : null}

            {items.length > 0 ? (
                <div className="lk-brutal__grid" role="list">
                    {items.map((item) => (
                        <LikeCard
                            key={item.like_id}
                            item={item}
                            busy={busyId === item.like_id}
                        />
                    ))}
                </div>
            ) : null}
        </>
    );
}

function ViewsPanel() {
    const items = useStrangerStore((s) => s.profileViewsList);
    const loading = useStrangerStore((s) => s.profileViewsListLoading);
    const busyId = useStrangerStore((s) => s.profileViewUnlockBusyId);

    useEffect(() => {
        void loadProfileViewsReceived();
    }, []);

    const showSkeletons = loading && items.length === 0;
    const showEmpty = !loading && items.length === 0;

    return (
        <>
            <p className="lk-brutal__lede">افرادی که پروفایل تو رو دیدن</p>

            {showSkeletons ? (
                <div className="lk-brutal__grid" aria-busy="true">
                    {[0, 1, 2, 3].map((i) => (
                        <div key={i} className="lk-brutal__card lk-brutal__card--skeleton" />
                    ))}
                </div>
            ) : null}

            {showEmpty ? (
                <div className="lk-brutal__empty lk-brutal__empty--soft">
                    <div className="lk-empty-heart" aria-hidden="true">
                        <span className="lk-empty-heart__orbit lk-empty-heart__orbit--a" />
                        <span className="lk-empty-heart__orbit lk-empty-heart__orbit--b" />
                        <span className="lk-empty-heart__core lk-empty-heart__core--views">
                            <EyeIcon size={30} />
                        </span>
                    </div>
                    <p className="lk-brutal__empty-title">هنوز کسی پروفایلت رو ندیده</p>
                    <p className="lk-brutal__empty-desc">وقتی کسی پروفایلت رو باز کنه اینجا می‌بینی</p>
                </div>
            ) : null}

            {items.length > 0 ? (
                <div className="lk-brutal__grid" role="list">
                    {items.map((item) => (
                        <ProfileViewCard
                            key={item.profile_view_id}
                            item={item}
                            busy={busyId === item.profile_view_id}
                        />
                    ))}
                </div>
            ) : null}
        </>
    );
}

export function LikesScreen() {
    const likesEnabled = useStrangerStore((s) => s.likesEnabled);
    const profileViewsEnabled = useStrangerStore((s) => s.profileViewsEnabled);
    const inboxTab = useStrangerStore((s) => s.likesInboxTab);
    const likesReceivedCount = useStrangerStore((s) => s.likesReceivedCount);
    const profileViewsReceivedCount = useStrangerStore((s) => s.profileViewsReceivedCount);
    const unlockLikeConfirm = useStrangerStore((s) => s.unlockLikeConfirm);
    const unlockProfileViewConfirm = useStrangerStore((s) => s.unlockProfileViewConfirm);

    const showTabBar = likesEnabled && profileViewsEnabled;
    const activeTab: LikesInboxTab = !likesEnabled && profileViewsEnabled
        ? 'views'
        : showTabBar && inboxTab === 'views'
            ? 'views'
            : 'likes';

    const count = activeTab === 'views' ? profileViewsReceivedCount : likesReceivedCount;
    const countLabel = count > 0 ? count.toLocaleString('fa-IR') : null;
    const headerTitle = activeTab === 'views' ? 'بازدیدها' : 'لایک‌ها';

    return (
        <section id="screen-likes" className="screen screen-likes screen-likes--brutal active">
            <div className="lk-brutal">
                <header className="lk-brutal__header">
                    <span className="lk-brutal__header-spacer" aria-hidden="true" />
                    <h1 className="lk-brutal__title">{headerTitle}</h1>
                    {countLabel ? (
                        <span className="lk-brutal__count" aria-label={`${countLabel} مورد`}>
                            {countLabel}
                        </span>
                    ) : (
                        <span className="lk-brutal__header-spacer" aria-hidden="true" />
                    )}
                </header>

                <LikesInboxTabs
                    tab={activeTab}
                    showViews={showTabBar}
                    onChange={setLikesInboxTabAndLoad}
                />

                {activeTab === 'views' ? <ViewsPanel /> : null}
                {activeTab === 'likes' && likesEnabled ? <LikesPanel /> : null}
            </div>

            {unlockLikeConfirm
                ? createPortal(
                    <div
                        className="modal-overlay open lk-brutal-modal-overlay"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="unlock-like-title"
                        dir="rtl"
                        onClick={(e) => {
                            if (e.target === e.currentTarget) {
                                closeUnlockLikeConfirm();
                            }
                        }}
                    >
                        <div className="lk-brutal-modal">
                            <div className="lk-brutal-modal__icon" aria-hidden="true">
                                <LockIcon size={26} />
                            </div>
                            <h2 id="unlock-like-title" className="lk-brutal-modal__title">
                                باز کردن لایک
                            </h2>
                            <p className="lk-brutal-modal__desc">
                                پروفایل این کاربر رو باز کنی؟
                            </p>
                            <div className="lk-brutal-modal__actions">
                                <button
                                    type="button"
                                    className="lk-brutal-modal__btn lk-brutal-modal__btn--primary"
                                    onClick={() => void confirmUnlockLike()}
                                >
                                    باز کن
                                </button>
                                <button
                                    type="button"
                                    className="lk-brutal-modal__btn lk-brutal-modal__btn--ghost"
                                    onClick={() => closeUnlockLikeConfirm()}
                                >
                                    انصراف
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )
                : null}

            {unlockProfileViewConfirm
                ? createPortal(
                    <div
                        className="modal-overlay open lk-brutal-modal-overlay"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="unlock-profile-view-title"
                        dir="rtl"
                        onClick={(e) => {
                            if (e.target === e.currentTarget) {
                                closeUnlockProfileViewConfirm();
                            }
                        }}
                    >
                        <div className="lk-brutal-modal">
                            <div className="lk-brutal-modal__icon" aria-hidden="true">
                                <LockIcon size={26} />
                            </div>
                            <h2 id="unlock-profile-view-title" className="lk-brutal-modal__title">
                                باز کردن بازدید
                            </h2>
                            <p className="lk-brutal-modal__desc">
                                ببینی کی پروفایلت رو دیده؟
                            </p>
                            <div className="lk-brutal-modal__actions">
                                <button
                                    type="button"
                                    className="lk-brutal-modal__btn lk-brutal-modal__btn--primary"
                                    onClick={() => void confirmUnlockProfileView()}
                                >
                                    باز کن
                                </button>
                                <button
                                    type="button"
                                    className="lk-brutal-modal__btn lk-brutal-modal__btn--ghost"
                                    onClick={() => closeUnlockProfileViewConfirm()}
                                >
                                    انصراف
                                </button>
                            </div>
                        </div>
                    </div>,
                    document.body,
                )
                : null}
        </section>
    );
}
