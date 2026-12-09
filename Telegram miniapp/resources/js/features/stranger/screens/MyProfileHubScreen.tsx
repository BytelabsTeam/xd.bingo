import { useEffect, useMemo, useRef, useState } from 'react';
import {
    BIO_MAX_LENGTH,
    openEditProfile,
    saveProfileBio,
} from '@/features/stranger/controllers/editProfileController';
import { openMyProfile } from '@/features/stranger/controllers/profileController';
import { openReferral } from '@/features/stranger/controllers/referralController';
import { openSettings } from '@/features/stranger/controllers/settingsController';
import { openDesiredTagsPage } from '@/features/stranger/controllers/desiredTagsController';
import { openPlans } from '@/features/stranger/controllers/plansController';
import { useStrangerStore } from '../state/strangerStore';
import { getCachedProfileCompletionProgress, getDefaultAvatarUrl } from '../helpers';
import { IconEditProfile, IconMatchHeart, IconReferral, IconSettings, IconSupport, IconWallet } from '@/components/ui/AppIcon';
import { openSupport } from '@/features/stranger/controllers/supportController';
import { VerifiedBadge } from '../components/VerifiedBadge';
import { ProfileCompletionRing } from '../components/ProfileCompletionRing';

export function MyProfileHubScreen() {
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const profileComplete = useStrangerStore((s) => s.profileComplete);
    const showToast = useStrangerStore((s) => s.showToast);
    const defaultAvatar = getDefaultAvatarUrl(cachedProfile?.gender);
    const verified = Boolean(cachedProfile?.is_verified);
    const bio = (cachedProfile?.bio || '').trim();
    const displayName = cachedProfile?.display_name || '…';
    const completion = useMemo(
        () => getCachedProfileCompletionProgress(cachedProfile, profileComplete),
        [cachedProfile, profileComplete],
    );
    const showCompletionRing = completion.percent < 100;

    const [editingBio, setEditingBio] = useState(false);
    const [bioDraft, setBioDraft] = useState(bio);
    const [bioSaving, setBioSaving] = useState(false);
    const [bioError, setBioError] = useState(false);
    const bioInputRef = useRef<HTMLTextAreaElement | null>(null);

    useEffect(() => {
        if (!editingBio) {
            setBioDraft(bio);
            setBioError(false);
        }
    }, [bio, editingBio]);

    useEffect(() => {
        if (!editingBio) {
            return;
        }
        const id = window.setTimeout(() => {
            const el = bioInputRef.current;
            if (!el) {
                return;
            }
            el.focus();
            const len = el.value.length;
            el.setSelectionRange(len, len);
        }, 40);
        return () => window.clearTimeout(id);
    }, [editingBio]);

    const startBioEdit = () => {
        setBioDraft(bio);
        setBioError(false);
        setEditingBio(true);
    };

    const cancelBioEdit = () => {
        if (bioSaving) {
            return;
        }
        setBioDraft(bio);
        setBioError(false);
        setEditingBio(false);
    };

    const saveBio = () => {
        if (bioSaving) {
            return;
        }
        const next = bioDraft.trim();
        if (!next) {
            setBioError(true);
            bioInputRef.current?.focus();
            return;
        }
        if (next === bio) {
            setBioError(false);
            setEditingBio(false);
            return;
        }
        setBioError(false);
        setBioSaving(true);
        void saveProfileBio(bioDraft)
            .then(() => {
                setEditingBio(false);
                showToast('بایو ذخیره شد', 'success');
            })
            .catch((err) => {
                showToast(err instanceof Error ? err.message : 'ذخیره بایو نشد', 'error');
            })
            .finally(() => setBioSaving(false));
    };

    return (
        <section
            id="screen-profile-hub"
            className="screen active screen-profile-hub screen-profile-hub--brutal"
        >
            <div className="ph-brutal">
                <header className="ph-brutal__header">
                    <button
                        type="button"
                        className="ph-brutal__icon-btn"
                        aria-label="تنظیمات"
                        id="btn-open-settings"
                        onClick={() => openSettings()}
                    >
                        <IconSettings width={22} height={22} />
                    </button>

                    <h1 className="ph-brutal__title">پروفایل</h1>

                    <button
                        type="button"
                        className="ph-brutal__icon-btn"
                        aria-label="ویرایش پروفایل"
                        onClick={() => openEditProfile().catch(() => {})}
                    >
                        <IconEditProfile width={22} height={22} />
                    </button>
                </header>

                <button
                    type="button"
                    className={`ph-brutal__avatar-btn${showCompletionRing ? ' ph-brutal__avatar-btn--progress' : ''}`}
                    aria-label={
                        showCompletionRing
                            ? `تکمیل پروفایل ${completion.percent.toLocaleString('fa-IR')} درصد`
                            : 'مشاهده پروفایل من'
                    }
                    id="btn-open-my-profile"
                    onClick={() => {
                        if (showCompletionRing) {
                            void openEditProfile().catch(() => {});
                            return;
                        }
                        void openMyProfile().catch(() => {});
                    }}
                >
                    <ProfileCompletionRing
                        percent={completion.percent}
                        show={showCompletionRing}
                    >
                        <img
                            id="me-avatar"
                            key={cachedProfile?.avatar_url || defaultAvatar}
                            src={cachedProfile?.avatar_url || defaultAvatar}
                            alt=""
                            className="ph-brutal__avatar"
                            draggable={false}
                        />
                    </ProfileCompletionRing>
                </button>

                <h2 className="ph-brutal__name" id="me-display-name">
                    {displayName}
                    {verified ? (
                        <VerifiedBadge className="verified-badge ph-brutal__verified" />
                    ) : null}
                </h2>

                {editingBio ? (
                    <div className={`ph-brutal__bio-edit${bioError ? ' is-invalid' : ''}`}>
                        <textarea
                            ref={bioInputRef}
                            className="ph-brutal__bio-input"
                            value={bioDraft}
                            maxLength={BIO_MAX_LENGTH}
                            rows={4}
                            disabled={bioSaving}
                            placeholder="درباره خودت بنویس..."
                            aria-label="بایو"
                            aria-invalid={bioError}
                            aria-describedby={bioError ? 'ph-bio-error' : undefined}
                            onChange={(e) => {
                                setBioDraft(e.target.value);
                                if (bioError && e.target.value.trim()) {
                                    setBioError(false);
                                }
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Escape') {
                                    e.preventDefault();
                                    cancelBioEdit();
                                }
                            }}
                        />
                        {bioError ? (
                            <span id="ph-bio-error" className="ph-brutal__bio-error" role="alert">
                                یه چیزی بنویس.
                            </span>
                        ) : null}
                        <div className="ph-brutal__bio-edit-bar">
                            <span className="ph-brutal__bio-count">
                                {bioDraft.length.toLocaleString('fa-IR')}/
                                {BIO_MAX_LENGTH.toLocaleString('fa-IR')}
                            </span>
                            <div className="ph-brutal__bio-edit-actions">
                                <button
                                    type="button"
                                    className="ph-brutal__bio-btn ph-brutal__bio-btn--ghost"
                                    disabled={bioSaving}
                                    onClick={cancelBioEdit}
                                >
                                    انصراف
                                </button>
                                <button
                                    type="button"
                                    className="ph-brutal__bio-btn ph-brutal__bio-btn--save"
                                    disabled={bioSaving}
                                    onClick={saveBio}
                                >
                                    {bioSaving ? 'در حال ذخیره…' : 'ذخیره'}
                                </button>
                            </div>
                        </div>
                    </div>
                ) : (
                    <button
                        type="button"
                        className="ph-brutal__bio"
                        onClick={startBioEdit}
                    >
                        {bio || 'هنوز چیزی ننوشتی؛ برای ویرایش بایو بزن'}
                    </button>
                )}

                <button
                    type="button"
                    className="ph-brutal__channel"
                    disabled
                    aria-disabled="true"
                >
                    + کانالت رو اضافه کن (به زودی)
                </button>

                <div className="ph-brutal__cards">
                    <button
                        type="button"
                        className="ph-brutal__card"
                        id="btn-open-plans"
                        onClick={() => openPlans()}
                    >
                        <IconWallet width={52} height={52} className="ph-brutal__card-icon" />
                        <span className="ph-brutal__card-title">پلن‌های اشتراک</span>
                        <span className="ph-brutal__card-sub">مشاهده و خرید پلن اشتراک</span>
                    </button>

                    <button
                        type="button"
                        className="ph-brutal__card"
                        id="btn-menu-open-referral"
                        onClick={() => openReferral().catch(() => {})}
                    >
                        <IconReferral width={52} height={52} className="ph-brutal__card-icon" />
                        <span className="ph-brutal__card-title">دعوت دوستان</span>
                        <span className="ph-brutal__card-sub">دوستات رو دعوت کن و پلن رایگان بگیر</span>
                    </button>

                    <button
                        type="button"
                        className="ph-brutal__card ph-brutal__card--desired"
                        id="btn-open-desired-tags"
                        onClick={() => openDesiredTagsPage().catch(() => {})}
                    >
                        <IconMatchHeart width={40} height={40} className="ph-brutal__card-icon" />
                        <span className="ph-brutal__card-copy">
                            <span className="ph-brutal__card-title">ترجیحات پارتنر</span>
                            <span className="ph-brutal__card-sub">بگو دنبال چه آدمی هستی</span>
                        </span>
                    </button>

                    <button
                        type="button"
                        className="ph-brutal__card ph-brutal__card--support"
                        id="btn-open-support"
                        onClick={() => openSupport().catch(() => {})}
                    >
                        <IconSupport width={40} height={40} className="ph-brutal__card-icon" />
                        <span className="ph-brutal__card-copy">
                            <span className="ph-brutal__card-title">تماس با پشتیبانی</span>
                            <span className="ph-brutal__card-sub">سؤال، مشکل یا پیشنهادت رو برامون بفرست</span>
                        </span>
                    </button>
                </div>
            </div>
        </section>
    );
}
