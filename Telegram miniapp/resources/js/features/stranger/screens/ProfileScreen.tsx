import { useEffect, useState } from 'react';
import { ProfileActions } from '../components/ProfileActions';
import { ProfileHero } from '../components/ProfileHero';
import { VerifiedBadge } from '../components/VerifiedBadge';
import { FirstChatBadge, shouldShowFirstChatBadge } from '../components/FirstChatBadge';
import { isOwnProfile as checkIsOwnProfile } from '../helpers';
import {
    formatAppearanceValues,
    groupProfileChipTags,
    partitionProfileOwnTags,
} from '../helpers/profileOwnTags';
import { lookingForLabel } from '@/platform/lib/lookingFor';
import { useStrangerStore } from '../state/strangerStore';
import { goBack } from '@/features/stranger/controllers/navigationController';
import { ProfileScreenSkeleton } from '@/components/ui/Skeleton';
import { IconChevronDown, IconChevronLeft } from '@/components/ui/AppIcon';
import { isPartnerAccountDeleted } from '@/platform/errors/partnerDeleted';

function placeLabel(profile: {
    city?: { name_en?: string; name_fa?: string } | null;
    province?: { name_en?: string; name_fa?: string } | null;
}): string | null {
    const city = profile.city?.name_en?.trim() || profile.city?.name_fa?.trim();
    const province = profile.province?.name_en?.trim() || profile.province?.name_fa?.trim();
    if (city && province && city !== province) {
        return `${city}, ${province}`;
    }
    return city || province || null;
}

function ProfileBackHeader() {
    return (
        <header className="pv-brutal__header">
            <button
                type="button"
                className="pv-brutal__back"
                aria-label="بازگشت"
                onClick={() => goBack()}
            >
                <IconChevronLeft width={22} height={22} />
            </button>
            <h1 className="pv-brutal__header-title">پروفایل</h1>
            <span className="pv-brutal__header-spacer" aria-hidden="true" />
        </header>
    );
}

const CHIP_TAGS_COLLAPSE_THRESHOLD = 6;

export function ProfileScreen() {
    const profile = useStrangerStore((s) => s.currentProfile);
    const cachedProfile = useStrangerStore((s) => s.cachedProfile);
    const profileLoading = useStrangerStore((s) => s.profileLoading);
    /** null = auto (collapsed when many chips). */
    const [tagsExpandedOverride, setTagsExpandedOverride] = useState<boolean | null>(null);

    useEffect(() => {
        setTagsExpandedOverride(null);
    }, [profile?.user_id]);

    if (profileLoading) {
        return (
            <section id="screen-profile" className="screen screen-profile pv-brutal active">
                <ProfileBackHeader />
                <ProfileScreenSkeleton />
            </section>
        );
    }
    if (!profile) return null;

    const deleted = isPartnerAccountDeleted(profile.account_status);
    const viewingOwnProfile = checkIsOwnProfile(profile, cachedProfile);
    const place = placeLabel(profile);
    const genderLabel = profile.gender === 'female'
        ? 'دختر'
        : profile.gender === 'male'
            ? 'پسر'
            : null;

    if (deleted) {
        return (
            <section id="screen-profile" className="screen screen-profile pv-brutal active">
                <ProfileBackHeader />
                <div className="pv-brutal__body">
                    <ProfileHero
                        profile={profile}
                        isOwnProfile={false}
                        showPresence={false}
                        brutal
                    />
                    <div className="pv-brutal__info">
                        <h1 className="pv-brutal__name">{profile.display_name || 'حساب حذف شده'}</h1>
                    </div>
                </div>
            </section>
        );
    }

    const ownTags = (profile.own_tags || [])
        .map((t) => ({
            ...t,
            name: (t.name || '').trim(),
        }))
        .filter((t) => t.name);
    const { appearanceRows, chipTags } = partitionProfileOwnTags(ownTags);
    const chipTagSections = groupProfileChipTags(chipTags);
    const hasAppearance = appearanceRows.length > 0;
    const hasChipTags = chipTags.length > 0;
    const hasBio = Boolean(profile.bio && profile.bio.trim());
    const lookingForText = lookingForLabel(profile.looking_for);
    const hasLookingFor = Boolean(lookingForText);
    const hasSelfText = Boolean(profile.self_text && profile.self_text.trim());
    const hasDesiredText = Boolean(profile.desired_text && profile.desired_text.trim());
    const hasOwnTags = hasAppearance || hasChipTags;
    const showEmptyState = !hasBio && !hasLookingFor && !hasSelfText && !hasDesiredText && !hasOwnTags;
    const tagsExpanded =
        tagsExpandedOverride ?? chipTags.length < CHIP_TAGS_COLLAPSE_THRESHOLD;
    const showChipList = tagsExpanded;

    const metaBits: string[] = [];
    if (profile.age != null) metaBits.push(`${profile.age}`);
    if (place) metaBits.push(place);
    if (profile.height != null) metaBits.push(`${profile.height} cm`);

    return (
        <section id="screen-profile" className="screen screen-profile pv-brutal active">
            <ProfileBackHeader />
            <div className="pv-brutal__body">
                <ProfileHero
                    profile={profile}
                    isOwnProfile={viewingOwnProfile}
                    showPresence={!viewingOwnProfile}
                    brutal
                />

                <div className="pv-brutal__info">
                    <div className="pv-brutal__name-row">
                        <div className="pv-brutal__name-group">
                            <h1 className="pv-brutal__name">{profile.display_name || 'کاربر'}</h1>
                            {profile.is_verified ? (
                                <VerifiedBadge className="pv-brutal__verified" />
                            ) : null}
                            {shouldShowFirstChatBadge(profile, { isOwnProfile: viewingOwnProfile }) ? (
                                <FirstChatBadge className="first-chat-badge pv-brutal__new" />
                            ) : null}
                        </div>
                        {genderLabel ? (
                            <span
                                className={`pv-brutal__gender pv-brutal__gender--${profile.gender === 'female' ? 'f' : 'm'}`}
                            >
                                {genderLabel}
                            </span>
                        ) : null}
                    </div>

                    {metaBits.length > 0 ? (
                        <p className="pv-brutal__meta">{metaBits.join(' · ')}</p>
                    ) : null}

                    {hasLookingFor ? (
                        <div className="pv-brutal__looking-for" role="status">
                            <span className="pv-brutal__looking-for-kicker">دنبال</span>
                            <span className="pv-brutal__looking-for-value">{lookingForText}</span>
                        </div>
                    ) : null}

                    {hasBio ? (
                        <div className="pv-brutal__panel">
                            <span className="pv-brutal__label">درباره</span>
                            <p className="pv-brutal__text">{profile.bio}</p>
                        </div>
                    ) : null}

                    {hasSelfText ? (
                        <div className="pv-brutal__panel">
                            <span className="pv-brutal__label">من چه جور آدمی هستم</span>
                            <p className="pv-brutal__text">{profile.self_text}</p>
                        </div>
                    ) : null}

                    {hasDesiredText ? (
                        <div className="pv-brutal__panel">
                            <span className="pv-brutal__label">دنبال چه آدماییم</span>
                            <p className="pv-brutal__text">{profile.desired_text}</p>
                        </div>
                    ) : null}

                    {hasAppearance ? (
                        <div className="pv-brutal__panel pv-brutal__panel--appearance">
                            <span className="pv-brutal__label">ظاهر</span>
                            <div className="pv-brutal__attrs" role="list">
                                {appearanceRows.map((row) => (
                                    <div
                                        key={row.slug}
                                        className="pv-brutal__attr"
                                        role="listitem"
                                    >
                                        <span className="pv-brutal__attr-label">{row.label}</span>
                                        <span className="pv-brutal__attr-value">
                                            {formatAppearanceValues(row.values)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ) : null}

                    {hasChipTags ? (
                        <div
                            className={`pv-brutal__panel pv-brutal__panel--tags${
                                tagsExpanded ? '' : ' is-collapsed'
                            }`}
                        >
                            <button
                                type="button"
                                className="pv-brutal__tags-toggle"
                                aria-expanded={tagsExpanded}
                                onClick={() => setTagsExpandedOverride(!tagsExpanded)}
                            >
                                <span className="pv-brutal__tags-toggle-text">
                                    <span className="pv-brutal__label">ویژگی‌ها</span>
                                    <span className="pv-brutal__tags-count">
                                        {chipTags.length.toLocaleString('fa-IR')}
                                    </span>
                                </span>
                                <IconChevronDown
                                    className="pv-brutal__tags-chevron"
                                    width={18}
                                    height={18}
                                />
                            </button>
                            {showChipList ? (
                                <div className="pv-brutal__tag-sections" role="list">
                                    {chipTagSections.map((section) => (
                                        <div
                                            key={section.category}
                                            className={`pv-brutal__tag-section pv-brutal__tag-section--${section.category.toLowerCase()}`}
                                            role="listitem"
                                        >
                                            <div className="pv-brutal__tag-section-head">
                                                <span className="pv-brutal__tag-section-label">
                                                    {section.label}
                                                </span>
                                                <span className="pv-brutal__tag-section-count">
                                                    {section.tags.length.toLocaleString('fa-IR')}
                                                </span>
                                            </div>
                                            <div className="pv-brutal__tags">
                                                {section.tags.map((tagItem) => (
                                                    <span
                                                        key={`own-${tagItem.id || tagItem.name}`}
                                                        className="pv-brutal__tag"
                                                    >
                                                        {tagItem.name}
                                                    </span>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            ) : null}
                        </div>
                    ) : null}

                    {profile.mbti ? (
                        <div className="pv-brutal__panel pv-brutal__panel--row">
                            <span className="pv-brutal__label">MBTI</span>
                            <span className="pv-brutal__mbti">{profile.mbti}</span>
                        </div>
                    ) : null}

                    {showEmptyState ? (
                        <div className="pv-brutal__empty">
                            <p>
                                {viewingOwnProfile
                                    ? 'هنوز جزئیات پروفایلت رو ننوشتی.'
                                    : 'این کاربر هنوز جزئیات پروفایل ننوشته.'}
                            </p>
                        </div>
                    ) : null}
                </div>
            </div>

            <div className="pv-brutal__footer">
                <ProfileActions profile={profile} isOwnProfile={viewingOwnProfile} brutal />
            </div>
        </section>
    );
}
