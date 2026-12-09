import type { UserMoreInfo, UserProfile } from '@/platform/api/types';
import { normalizeLookingFor } from '@/platform/lib/lookingFor';

/** Keep aligned with ownTagsController OWN_TAG_CATEGORIES / LABELS. */
const OWN_TAG_CATEGORIES = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
] as const;

const OWN_TAG_CATEGORY_LABELS: Record<string, string> = {
    Appearance: 'ظاهر',
    Personality: 'شخصیت',
    Habits: 'عادت‌ها',
    Lifestyle: 'سبک زندگی',
    Interests: 'علاقه‌مندی‌ها',
    Values: 'ارزش‌ها',
};

export type ProfileFillItem = {
    id: string;
    label: string;
    done: boolean;
    /** Optional fields do not block «ذخیره پروفایل» / Core bonus readiness. */
    required: boolean;
    /** CSS selector on edit form for scroll-into-view. */
    scrollSelector: string;
};

const MORE_INFO_FILL_FIELDS: ReadonlyArray<{
    id: keyof UserMoreInfo;
    label: string;
    scrollSelector: string;
}> = [
    { id: 'job', label: 'شغل', scrollSelector: '[data-field="edit_more_job"]' },
    { id: 'education', label: 'تحصیلات', scrollSelector: '[data-field="edit_more_education"]' },
    {
        id: 'field_of_study',
        label: 'رشته تحصیلی',
        scrollSelector: '[data-field="edit_more_field_of_study"]',
    },
    { id: 'exercise', label: 'ورزش', scrollSelector: '[data-field="edit_more_exercise"]' },
    { id: 'drinking', label: 'نوشیدنی', scrollSelector: '[data-field="edit_more_drinking"]' },
    { id: 'smoking', label: 'سیگار', scrollSelector: '[data-field="edit_more_smoking"]' },
];

function hasTextValue(value: string | null | undefined): boolean {
    return typeof value === 'string' && value.trim().length > 0;
}

function moreInfoValueDone(
    field: keyof UserMoreInfo,
    moreInfo: UserMoreInfo | null | undefined,
): boolean {
    if (!moreInfo) {
        return false;
    }
    const value = moreInfo[field];
    if (field === 'job' || field === 'field_of_study') {
        return hasTextValue(value);
    }
    return value != null && String(value).trim() !== '';
}

function categoryCountsFromTags(
    tags: Array<{ category?: string }> | null | undefined,
): Map<string, number> {
    const counts = new Map<string, number>();
    for (const tag of tags || []) {
        const category = (tag.category || '').trim();
        if (!category) {
            continue;
        }
        counts.set(category, (counts.get(category) ?? 0) + 1);
    }
    return counts;
}

export type ProfileFillSource = {
    verified: boolean;
    hasPhotos: boolean;
    displayName: string;
    bio: string;
    lookingFor: string | null | undefined;
    height: number | null;
    birthReady: boolean;
    gender: string;
    hasLocation: boolean;
    ownTags: Array<{ id?: number; category?: string }>;
    moreInfo: UserMoreInfo | null | undefined;
};

/** Build every fillable edit-profile slot that contributes to completion %. */
export function buildProfileFillItems(source: ProfileFillSource): ProfileFillItem[] {
    const hasLookingFor = normalizeLookingFor(source.lookingFor) != null;
    const heightDone = source.height != null
        && source.height >= 100
        && source.height <= 250;
    const categoryCounts = categoryCountsFromTags(source.ownTags);

    const items: ProfileFillItem[] = [
        {
            id: 'photos',
            label: 'عکس',
            done: source.hasPhotos,
            required: true,
            scrollSelector: '[data-field="edit_photos"]',
        },
        {
            id: 'display_name',
            label: 'نام نمایشی',
            done: source.displayName.trim().length >= 3,
            required: true,
            scrollSelector: '[data-field="edit_display_name"]',
        },
        {
            id: 'bio',
            label: 'درباره من',
            done: source.bio.trim().length > 0,
            required: true,
            scrollSelector: '[data-field="edit_bio"]',
        },
        {
            id: 'looking_for',
            label: 'دنبال چی می‌گردی',
            done: hasLookingFor,
            required: true,
            scrollSelector: '[data-field="edit_looking_for"]',
        },
        {
            id: 'height',
            label: 'قد',
            done: heightDone,
            required: true,
            scrollSelector: '[data-field="edit_height"]',
        },
    ];

    if (!source.verified) {
        items.push(
            {
                id: 'birth_date',
                label: 'تاریخ تولد',
                done: source.birthReady,
                required: true,
                scrollSelector: '[data-field="edit_birth_date"]',
            },
            {
                id: 'location',
                label: 'محل سکونت',
                done: source.hasLocation,
                required: true,
                scrollSelector: '[data-field="edit_location"]',
            },
        );
    }

    // Contract 11.0.0 v2: ≥1 Self tag per collectable type.
    for (const category of OWN_TAG_CATEGORIES) {
        items.push({
            id: `own_tags_${category}`,
            label: `تگ ${OWN_TAG_CATEGORY_LABELS[category] ?? category}`,
            done: (categoryCounts.get(category) ?? 0) > 0,
            required: true,
            scrollSelector: '[data-field="edit_own_tags"]',
        });
    }

    // Contract 11.0.0 v2: all more_info fields required for the enrichment badge.
    for (const field of MORE_INFO_FILL_FIELDS) {
        items.push({
            id: `more_${field.id}`,
            label: field.label,
            done: moreInfoValueDone(field.id, source.moreInfo),
            required: true,
            scrollSelector: field.scrollSelector,
        });
    }

    return items;
}

export function profileFillProgressFromItems(
    items: ProfileFillItem[],
    _options: { hasAnyOwnTag: boolean } = { hasAnyOwnTag: false },
): {
    done: number;
    total: number;
    percent: number;
    requiredDone: boolean;
} {
    const total = items.length;
    const done = items.filter((item) => item.done).length;
    const percent = total === 0 ? 100 : Math.round((done / total) * 100);
    const requiredDone = items.filter((item) => item.required).every((item) => item.done);
    return { done, total, percent, requiredDone };
}

/**
 * Contract 11.0.0 profile_completed v2 checklist (enrichment badge).
 * bio + height + all more_info + ≥1 Self tag per type + primary gallery photo.
 */
export function meetsProfileCompletionV2(profile: UserProfile | null | undefined): boolean {
    if (!profile) {
        return false;
    }

    if (!hasTextValue(profile.bio)) {
        return false;
    }

    if (typeof profile.height !== 'number' || profile.height < 100 || profile.height > 250) {
        return false;
    }

    const moreInfo = profile.more_info;
    for (const field of MORE_INFO_FILL_FIELDS) {
        if (!moreInfoValueDone(field.id, moreInfo)) {
            return false;
        }
    }

    const categoryCounts = categoryCountsFromTags(profile.own_tags);
    for (const category of OWN_TAG_CATEGORIES) {
        if ((categoryCounts.get(category) ?? 0) < 1) {
            return false;
        }
    }

    const photos = profile.photos ?? [];
    if (photos.length < 1) {
        return false;
    }
    if (!photos.some((photo) => photo.is_primary)) {
        return false;
    }

    return true;
}

export function profileToFillSource(profile: UserProfile | null | undefined): ProfileFillSource | null {
    if (!profile) {
        return null;
    }

    return {
        verified: Boolean(profile.is_verified),
        hasPhotos: (profile.photos?.length ?? 0) > 0 || Boolean(profile.has_custom_avatar),
        displayName: profile.display_name || '',
        bio: profile.bio || '',
        lookingFor: profile.looking_for,
        height: typeof profile.height === 'number' ? profile.height : null,
        birthReady: Boolean(profile.birth_year && profile.birth_month && profile.birth_day),
        gender: profile.gender || '',
        hasLocation: Boolean(profile.province && profile.city),
        ownTags: profile.own_tags || [],
        moreInfo: profile.more_info,
    };
}
