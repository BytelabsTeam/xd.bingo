import { apiGet } from './client';
import { CORE_BASE_URL } from './endpoints';
import type {
    LastSeenBucket,
    OnlineStatusVisibility,
    PartnerPresence,
    RealtimeConfig,
} from '@/features/chat/types';
import { meetsProfileCompletionV2 } from '@/features/stranger/helpers/profileFillProgress';
import { normalizeLookingFor } from '@/platform/lib/lookingFor';
import { resolvePrimaryFaceReady } from '@/platform/lib/primaryFaceReady';
import type {
    AiOnboardingStatus,
    BootstrapData,
    ChatRequestRef,
    ChatSessionItem,
    DiscoveryFilters,
    DiscoveryListMeta,
    PaginatedMeta,
    PlanEntitlement,
    PlanEntitlementsMap,
    PlanMeSnapshot,
    PlanPrice,
    PlanRemainingQuotas,
    PlanSubscriptionSnapshot,
    ProfilePhoto,
    ReferralCode,
    ReferralHubPreview,
    ReferralRewardsSummary,
    SubscriptionPlan,
    SubscriptionPlanRef,
    UserListItem,
    UserMoreInfo,
    UserProfile,
    OwnTag,
} from './types';

const LAST_SEEN_BUCKETS = new Set<string>([
    'Recently',
    'WeekAgo',
    'LongAgo',
    'just_now',
    'today',
    'yesterday',
    'this_week',
    'this_month',
    'long_ago',
]);

/** Normalize Core PartnerPresence (PascalCase buckets) for FE consumption. */
export function mapPartnerPresence(raw: unknown): PartnerPresence | undefined {
    if (!raw || typeof raw !== 'object') {
        return undefined;
    }
    const source = raw as Record<string, unknown>;
    const visibilityRaw = source.visibility;
    const visibility: OnlineStatusVisibility | undefined =
        visibilityRaw === 'Everybody' || visibilityRaw === 'Nobody'
            ? visibilityRaw
            : undefined;

    let last_seen_bucket: LastSeenBucket | undefined;
    if (source.last_seen_bucket === null) {
        last_seen_bucket = null;
    } else if (typeof source.last_seen_bucket === 'string' && LAST_SEEN_BUCKETS.has(source.last_seen_bucket)) {
        last_seen_bucket = source.last_seen_bucket as LastSeenBucket;
    }

    const presence: PartnerPresence = {};
    if (visibility) {
        presence.visibility = visibility;
    }
    if (typeof source.is_online === 'boolean') {
        presence.is_online = source.is_online;
    }
    if (source.last_seen_at === null || typeof source.last_seen_at === 'string') {
        presence.last_seen_at = source.last_seen_at as string | null;
    }
    if (last_seen_bucket !== undefined) {
        presence.last_seen_bucket = last_seen_bucket;
    }
    if (source.online_expires_at === null || typeof source.online_expires_at === 'string') {
        presence.online_expires_at = source.online_expires_at as string | null;
    }

    return Object.keys(presence).length > 0 ? presence : undefined;
}

const RANDOM_SEARCH_ACK_KEY = 'nahsenas_random_search_incomplete_ack';

/** Core → FE gender (Male → male). */
export function normalizeGender(gender: unknown): string | undefined {
    if (gender == null || gender === '') {
        return undefined;
    }
    const value = String(gender).toLowerCase();
    if (value === 'male' || value === 'female' || value === 'other') {
        return value;
    }
    return value;
}

/** FE → Core gender (male → Male). */
export function toCoreGender(gender: string): string {
    const value = gender.trim().toLowerCase();
    if (value === 'male') return 'Male';
    if (value === 'female') return 'Female';
    if (value === 'other') return 'Other';
    return gender;
}

export function genderLabel(gender: string | undefined): string | undefined {
    switch (gender) {
        case 'male':
            return 'پسر';
        case 'female':
            return 'دختر';
        case 'other':
            return 'سایر';
        default:
            return undefined;
    }
}

export function isVerifiedStatus(raw: Record<string, unknown>): boolean {
    if (typeof raw.is_verified === 'boolean') {
        return raw.is_verified;
    }
    const status = raw.verification_status;
    return typeof status === 'string' && status.toLowerCase() === 'verified';
}

function jalaliToGregorian(jy: number, jm: number, jd: number): [number, number, number] {
    let year = jy - 979;
    let month = jm - 1;
    let day = jd - 1;

    let jDayNo = 365 * year + Math.floor(year / 33) * 8 + Math.floor(((year % 33) + 3) / 4);
    for (let i = 0; i < month; i += 1) {
        jDayNo += i < 6 ? 31 : 30;
    }
    jDayNo += day;

    let gDayNo = jDayNo + 79;
    let gy = 1600 + 400 * Math.floor(gDayNo / 146097);
    gDayNo %= 146097;

    let leap = true;
    if (gDayNo >= 36525) {
        gDayNo -= 1;
        gy += 100 * Math.floor(gDayNo / 36524);
        gDayNo %= 36524;
        if (gDayNo >= 365) {
            gDayNo += 1;
        } else {
            leap = false;
        }
    }

    gy += 4 * Math.floor(gDayNo / 1461);
    gDayNo %= 1461;

    if (gDayNo >= 366) {
        leap = false;
        gDayNo -= 1;
        gy += Math.floor(gDayNo / 365);
        gDayNo %= 365;
    }

    const gDaysInMonth = [0, 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    let gm = 1;
    for (; gm <= 12 && gDayNo >= gDaysInMonth[gm]; gm += 1) {
        gDayNo -= gDaysInMonth[gm];
    }
    return [gy, gm, gDayNo + 1];
}

function gregorianToJalali(gy: number, gm: number, gd: number): [number, number, number] {
    const gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    const gy2 = gm > 2 ? gy + 1 : gy;
    let days = 355666 + 365 * gy + Math.floor((gy2 + 3) / 4)
        - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400)
        + gd + gDaysInMonth[gm - 1];
    let jy = -1595 + 33 * Math.floor(days / 12053);
    days %= 12053;
    jy += 4 * Math.floor(days / 1461);
    days %= 1461;
    if (days > 365) {
        jy += Math.floor((days - 1) / 365);
        days = (days - 1) % 365;
    }
    const jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
    const jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
    return [jy, jm, jd];
}

export function jalaliPartsToGregorianDate(year: number, month: number, day: number): string {
    const [gy, gm, gd] = jalaliToGregorian(year, month, day);
    return `${String(gy).padStart(4, '0')}-${String(gm).padStart(2, '0')}-${String(gd).padStart(2, '0')}`;
}

export function birthPartsFromCore(raw: Record<string, unknown>): {
    birth_year?: number;
    birth_month?: number;
    birth_day?: number;
} {
    const by = Number(raw.birth_year);
    const bm = Number(raw.birth_month);
    const bd = Number(raw.birth_day);
    if (by >= 1300 && bm > 0 && bd > 0) {
        return { birth_year: by, birth_month: bm, birth_day: bd };
    }

    const birthDate = raw.birth_date;
    if (typeof birthDate === 'string' && /^\d{4}-\d{2}-\d{2}/.test(birthDate)) {
        const [gy, gm, gd] = birthDate.slice(0, 10).split('-').map(Number);
        const [jy, jm, jd] = gregorianToJalali(gy, gm, gd);
        return { birth_year: jy, birth_month: jm, birth_day: jd };
    }

    return {};
}

export function resolveCoreAssetUrl(value: unknown): string | undefined {
    if (typeof value !== 'string' || !value) {
        return undefined;
    }
    if (value.startsWith('http://') || value.startsWith('https://')) {
        // Core `asset()` may use APP_URL which differs from the MiniApp-facing
        // CORE_BASE_URL — rewrite public storage URLs onto the configured origin.
        try {
            const parsed = new URL(value);
            const storageIdx = parsed.pathname.indexOf('/storage/');
            if (storageIdx >= 0) {
                return `${CORE_BASE_URL}${parsed.pathname.slice(storageIdx)}${parsed.search}`;
            }
        } catch {
            // keep original absolute URL
        }
        return value;
    }
    let path = value.replace(/^\//, '');
    if (!path.startsWith('storage/')) {
        path = `storage/${path}`;
    }
    return `${CORE_BASE_URL}/${path}`;
}

function mapLocationRef(value: unknown): UserProfile['province'] {
    if (typeof value === 'string' && value) {
        return { name_fa: value, name_en: '' };
    }
    if (!value || typeof value !== 'object') {
        return undefined;
    }
    const loc = value as Record<string, unknown>;
    const nameFa = String(loc.name_fa ?? loc.name ?? '');
    const nameEn = String(loc.name_en ?? loc.slug ?? '');
    if (!nameFa && !nameEn && !loc.id) {
        return undefined;
    }
    return {
        id: Number(loc.id || 0) || undefined,
        name_fa: nameFa,
        name_en: nameEn,
    };
}

export function mapProfilePhotos(photos: unknown): ProfilePhoto[] {
    if (!Array.isArray(photos)) {
        return [];
    }
    const mapped: ProfilePhoto[] = [];
    for (const photo of photos) {
        if (!photo || typeof photo !== 'object') {
            continue;
        }
        const row = photo as Record<string, unknown>;
        const url = resolveCoreAssetUrl(row.url) ?? (typeof row.url === 'string' ? row.url : '');
        if (!url) {
            continue;
        }
        mapped.push({
            id: Number(row.id || 0),
            url,
            sort_order: Number(row.sort_order || 0),
            is_primary: Boolean(row.is_primary),
            face_detected: row.face_detected == null ? null : Boolean(row.face_detected),
            analysis_pending: Boolean(row.analysis_pending),
        });
    }
    mapped.sort((a, b) => a.sort_order - b.sort_order);
    return mapped;
}

function resolveAge(raw: Record<string, unknown>): number | undefined {
    if (typeof raw.age === 'number') {
        return raw.age;
    }
    const birthDate = raw.birth_date;
    if (typeof birthDate === 'string' && /^\d{4}-\d{2}-\d{2}/.test(birthDate)) {
        const [y, m, d] = birthDate.slice(0, 10).split('-').map(Number);
        const birth = new Date(y, m - 1, d);
        const today = new Date();
        let age = today.getFullYear() - birth.getFullYear();
        const beforeBirthday =
            today.getMonth() < birth.getMonth()
            || (today.getMonth() === birth.getMonth() && today.getDate() < birth.getDate());
        if (beforeBirthday) {
            age -= 1;
        }
        return Math.max(0, age);
    }
    return undefined;
}

/**
 * Contract 11.0.0: `profile_completed` is the v2 enrichment badge (bio, height,
 * all more_info, Self tags per type, primary photo) — no reward.
 *
 * Trust Core's boolean on slim payloads (bootstrap often omits more_info/tags).
 * On full Profile responses that include `more_info` / `own_tags`, never accept a
 * Core `true` that still fails the v2 checklist (guards pre-11.0.0 Core v1:
 * height + ≥1 Self tag).
 */
function isProfileComplete(raw: Record<string, unknown>, mapped: UserProfile): boolean {
    const coreFlag = typeof raw.profile_completed === 'boolean'
        ? raw.profile_completed
        : typeof raw.profile_complete === 'boolean'
            ? raw.profile_complete
            : null;

    if (coreFlag === false) {
        return false;
    }

    const hasRichCompletionPayload = (raw.more_info != null && typeof raw.more_info === 'object')
        || Array.isArray(raw.own_tags)
        || Array.isArray(raw.photos);

    if (coreFlag === true) {
        if (hasRichCompletionPayload && !meetsProfileCompletionV2(mapped)) {
            return false;
        }
        return true;
    }

    // No Core flag — never invent from legacy height + one tag.
    return meetsProfileCompletionV2(mapped);
}

function mapTagList(raw: unknown): OwnTag[] | undefined {
    if (!Array.isArray(raw)) {
        return undefined;
    }
    const mapped: OwnTag[] = [];
    for (const item of raw) {
        if (!item || typeof item !== 'object') {
            continue;
        }
        const row = item as Record<string, unknown>;
        const id = Number(row.id ?? 0);
        const name = String(row.name ?? '').trim();
        if (id <= 0 || !name) {
            continue;
        }
        const groupId = Number(row.group_id ?? 0);
        const groupSlug = typeof row.group_slug === 'string' ? row.group_slug.trim() : '';
        const sourceRaw = typeof row.source === 'string' ? row.source.trim() : '';
        mapped.push({
            id,
            name,
            category: String(row.category ?? ''),
            // Contract 6.0.0: static catalog — tag_id is a deprecated alias of id.
            tag_id: id,
            is_active: typeof row.is_active === 'boolean' ? row.is_active : undefined,
            sort_order: typeof row.sort_order === 'number' ? row.sort_order : undefined,
            ...(groupId > 0 ? { group_id: groupId } : {}),
            ...(groupSlug ? { group_slug: groupSlug } : {}),
            ...(sourceRaw ? { source: sourceRaw } : {}),
        });
    }
    return mapped;
}

function mapOwnTags(raw: Record<string, unknown>): UserProfile['own_tags'] {
    return mapTagList(raw.own_tags);
}

/** Normalize Core 7.2.0 nested `more_info` (always return object with nullables). */
function mapUserMoreInfo(raw: unknown): UserMoreInfo {
    const source = raw && typeof raw === 'object' ? raw as Record<string, unknown> : {};
    const asNullableString = (value: unknown): string | null => {
        if (value == null) {
            return null;
        }
        if (typeof value !== 'string') {
            return null;
        }
        const trimmed = value.trim();
        return trimmed === '' ? null : trimmed;
    };

    return {
        job: asNullableString(source.job),
        education: asNullableString(source.education),
        field_of_study: asNullableString(source.field_of_study),
        exercise: asNullableString(source.exercise),
        drinking: asNullableString(source.drinking),
        smoking: asNullableString(source.smoking),
    };
}

/** Normalize Core Profile / PublicProfile / discovery card → FE UserProfile. */
export function mapCoreProfile(
    rawInput: Record<string, unknown> | null | undefined,
    fallbackUserId?: number,
): UserProfile {
    const raw = rawInput && typeof rawInput === 'object' ? rawInput : {};
    const nested = (raw.user ?? raw.member ?? raw.profile) as Record<string, unknown> | undefined;
    const source = nested && typeof nested === 'object' ? { ...raw, ...nested } : raw;

    const gender = normalizeGender(source.gender);
    const photos = mapProfilePhotos(source.photos);
    const primary = photos.find((p) => p.is_primary) || photos[0];
    const avatar = resolveCoreAssetUrl(source.avatar_url)
        ?? resolveCoreAssetUrl(source.avatar_path)
        ?? primary?.url;
    const birth = birthPartsFromCore(source);
    const userId = Number(source.user_id ?? source.id ?? fallbackUserId ?? 0) || undefined;

    const mapped: UserProfile = {
        user_id: userId,
        display_name: String(source.display_name ?? ''),
        gender,
        gender_label: genderLabel(gender),
        has_gender_selected: Boolean(gender),
        avatar_url: avatar,
        has_custom_avatar: Boolean(photos.length || avatar),
        age: resolveAge(source),
        height: typeof source.height === 'number' && Number.isFinite(source.height)
            ? source.height
            : (source.height === null ? null : undefined),
        province: mapLocationRef(source.province),
        city: mapLocationRef(source.city),
        is_verified: isVerifiedStatus(source),
        bio: (source.bio as string | null | undefined) ?? null,
        looking_for: 'looking_for' in source
            ? normalizeLookingFor(source.looking_for)
            : undefined,
        self_text: (source.self_text as string | null | undefined) ?? null,
        desired_text: (source.desired_text as string | null | undefined) ?? null,
        photos,
        ...birth,
    };

    mapped.primary_face_ready = resolvePrimaryFaceReady(source.primary_face_ready, photos);

    const ownTags = mapOwnTags(source);
    if (ownTags) {
        mapped.own_tags = ownTags;
    }
    const desiredTags = mapTagList(source.desired_tags);
    if (desiredTags) {
        mapped.desired_tags = desiredTags;
    }
    if (typeof source.own_tags_max_per_user === 'number' && Number.isFinite(source.own_tags_max_per_user)) {
        mapped.own_tags_max_per_user = Math.max(0, Number(source.own_tags_max_per_user));
    }
    if (source.profile_completion_version === null) {
        mapped.profile_completion_version = null;
    } else if (typeof source.profile_completion_version === 'number' && Number.isFinite(source.profile_completion_version)) {
        mapped.profile_completion_version = Number(source.profile_completion_version);
    }

    if (typeof source.onboarding_completed === 'boolean') {
        mapped.onboarding_completed = source.onboarding_completed;
    }
    if (typeof source.onboarding_tag_restart_available === 'boolean') {
        mapped.onboarding_tag_restart_available = source.onboarding_tag_restart_available;
    }
    if (source.onboarding_tag_restart_used_at === null || typeof source.onboarding_tag_restart_used_at === 'string') {
        mapped.onboarding_tag_restart_used_at = source.onboarding_tag_restart_used_at as string | null;
    }
    if (typeof source.is_admin === 'boolean') {
        mapped.is_admin = source.is_admin;
    }
    if (typeof source.is_beta === 'boolean') {
        mapped.is_beta = source.is_beta;
    }
    if (typeof source.break_enabled === 'boolean') {
        mapped.break_enabled = source.break_enabled;
    }
    if (source.boost_expires_at === null) {
        mapped.boost_expires_at = null;
    } else if (typeof source.boost_expires_at === 'string') {
        mapped.boost_expires_at = source.boost_expires_at;
    }

    if (!mapped.province?.id && Number(source.province_id) > 0) {
        mapped.province = {
            ...(mapped.province || { name_en: '', name_fa: '' }),
            id: Number(source.province_id),
        };
    }
    if (!mapped.city?.id && Number(source.city_id) > 0) {
        mapped.city = {
            ...(mapped.city || { name_en: '', name_fa: '' }),
            id: Number(source.city_id),
        };
    }

    if (typeof source.has_chat === 'boolean') {
        mapped.has_chat = source.has_chat;
    }

    if (typeof source.liked === 'boolean') {
        mapped.liked = source.liked;
    }

    const presence = mapPartnerPresence(source.presence);
    if (presence) {
        mapped.presence = presence;
    }

    if (source.chat_session_id === null) {
        mapped.chat_session_id = null;
        (mapped as UserListItem).is_active_chat_partner = false;
    } else if (source.chat_session_id != null && Number(source.chat_session_id) > 0) {
        mapped.chat_session_id = Number(source.chat_session_id);
        (mapped as UserListItem).is_active_chat_partner = true;
    }

    mapped.more_info = mapUserMoreInfo(source.more_info);

    mapped.is_complete = isProfileComplete(source, mapped);
    return mapped;
}

/** Build a UserProfile from onboarding status + optional `/account/me` payload. */
export function mapOnboardingStatusToProfile(
    status: AiOnboardingStatus,
    me?: Record<string, unknown> | null,
): UserProfile {
    const fromMe = me && Object.keys(me).length > 0 ? mapCoreProfile(me) : mapCoreProfile({});
    const photos = mapProfilePhotos(status.photos);
    const primary = photos.find((p) => p.is_primary) || photos[0];
    const statusOwnTags = mapOwnTags({ own_tags: status.own_tags ?? [] });

    return {
        ...fromMe,
        user_id: fromMe.user_id ?? (Number(me?.id ?? 0) || undefined),
        display_name: fromMe.display_name?.trim() || String(me?.display_name ?? ''),
        photos: photos.length > 0 ? photos : fromMe.photos,
        own_tags: (statusOwnTags?.length ?? 0) > 0 ? statusOwnTags : fromMe.own_tags,
        self_text: status.self_text?.trim()
            ? status.self_text
            : fromMe.self_text,
        desired_text: status.desired_text?.trim()
            ? status.desired_text
            : fromMe.desired_text,
        avatar_url: fromMe.avatar_url || primary?.url,
        has_custom_avatar: Boolean(photos.length || fromMe.avatar_url || fromMe.has_custom_avatar),
        has_gender_selected: fromMe.has_gender_selected ?? Boolean(fromMe.gender),
        is_complete: fromMe.is_complete ?? true,
        primary_face_ready: resolvePrimaryFaceReady(status.primary_face_ready, photos)
            || fromMe.primary_face_ready,
    };
}

/** Merge handoff cache with bootstrap API profile — API wins on non-empty fields. */
export function mergeUserProfiles(
    handoff: UserProfile | null,
    fromApi: UserProfile | null,
): UserProfile | null {
    if (!handoff && !fromApi) {
        return null;
    }
    if (!handoff) {
        return fromApi;
    }
    if (!fromApi) {
        return handoff;
    }

    return {
        ...handoff,
        ...fromApi,
        user_id: fromApi.user_id || handoff.user_id,
        display_name: fromApi.display_name?.trim() || handoff.display_name,
        avatar_url: fromApi.avatar_url || handoff.avatar_url,
        photos: (fromApi.photos?.length ?? 0) > 0 ? fromApi.photos : handoff.photos,
        // Prefer non-empty own_tags from either side (PublicProfile / discovery 4.0.0+).
        own_tags: (fromApi.own_tags?.length ?? 0) > 0
            ? fromApi.own_tags
            : handoff.own_tags,
        desired_tags: (fromApi.desired_tags?.length ?? 0) > 0
            ? fromApi.desired_tags
            : handoff.desired_tags,
        own_tags_max_per_user: fromApi.own_tags_max_per_user ?? handoff.own_tags_max_per_user,
        profile_completion_version: fromApi.profile_completion_version !== undefined
            ? fromApi.profile_completion_version
            : handoff.profile_completion_version,
        province: fromApi.province?.id || fromApi.province?.name_fa
            ? fromApi.province
            : handoff.province,
        city: fromApi.city?.id || fromApi.city?.name_fa
            ? fromApi.city
            : handoff.city,
        bio: fromApi.bio?.trim() ? fromApi.bio : handoff.bio,
        looking_for: fromApi.looking_for !== undefined ? fromApi.looking_for : handoff.looking_for,
        self_text: fromApi.self_text?.trim() ? fromApi.self_text : handoff.self_text,
        desired_text: fromApi.desired_text?.trim() ? fromApi.desired_text : handoff.desired_text,
        gender: fromApi.gender || handoff.gender,
        gender_label: fromApi.gender_label || handoff.gender_label,
        age: fromApi.age ?? handoff.age,
        height: fromApi.height !== undefined ? fromApi.height : handoff.height,
        birth_year: fromApi.birth_year ?? handoff.birth_year,
        birth_month: fromApi.birth_month ?? handoff.birth_month,
        birth_day: fromApi.birth_day ?? handoff.birth_day,
        is_verified: fromApi.is_verified ?? handoff.is_verified,
        is_complete: fromApi.is_complete ?? handoff.is_complete,
        has_gender_selected: fromApi.has_gender_selected ?? handoff.has_gender_selected,
        has_custom_avatar: fromApi.has_custom_avatar ?? handoff.has_custom_avatar,
        primary_face_ready: fromApi.primary_face_ready ?? handoff.primary_face_ready,
        break_enabled: typeof fromApi.break_enabled === 'boolean'
            ? fromApi.break_enabled
            : handoff.break_enabled,
        boost_expires_at: fromApi.boost_expires_at !== undefined
            ? fromApi.boost_expires_at
            : handoff.boost_expires_at,
    };
}

export function getRandomSearchIncompleteAck(): boolean {
    return sessionStorage.getItem(RANDOM_SEARCH_ACK_KEY) === '1';
}

export function setRandomSearchIncompleteAck(value = true): void {
    if (value) {
        sessionStorage.setItem(RANDOM_SEARCH_ACK_KEY, '1');
    } else {
        sessionStorage.removeItem(RANDOM_SEARCH_ACK_KEY);
    }
}

function extractListItems(response: unknown): unknown[] {
    if (Array.isArray(response)) {
        return response;
    }
    if (!response || typeof response !== 'object') {
        return [];
    }
    const obj = response as Record<string, unknown>;
    for (const key of ['items', 'data', 'requests', 'users', 'blocks', 'transactions', 'sessions', 'provinces', 'cities']) {
        const value = obj[key];
        if (Array.isArray(value)) {
            return value;
        }
    }
    return [];
}

/** Normalize Core DiscoveryFilters (contract 6.10.0). Null / empty → null. */
export function mapDiscoveryFilters(raw: unknown): DiscoveryFilters | null {
    if (raw == null || typeof raw !== 'object') {
        return null;
    }
    const source = raw as Record<string, unknown>;
    const ageMin = source.age_min == null || source.age_min === ''
        ? null
        : Number(source.age_min);
    const ageMax = source.age_max == null || source.age_max === ''
        ? null
        : Number(source.age_max);
    const provinceId = source.province_id == null || source.province_id === ''
        ? null
        : Number(source.province_id);
    const cityId = source.city_id == null || source.city_id === ''
        ? null
        : Number(source.city_id);

    const filters: DiscoveryFilters = {
        age_min: ageMin != null && Number.isFinite(ageMin) ? ageMin : null,
        age_max: ageMax != null && Number.isFinite(ageMax) ? ageMax : null,
        province_id: provinceId != null && Number.isFinite(provinceId) && provinceId > 0
            ? provinceId
            : null,
        city_id: cityId != null && Number.isFinite(cityId) && cityId > 0
            ? cityId
            : null,
    };

    if (
        filters.age_min == null
        && filters.age_max == null
        && filters.province_id == null
        && filters.city_id == null
    ) {
        return null;
    }
    return filters;
}

/** Map Core Discovery `expires_at` — null means active frozen feed (contract 8.0.0). */
function mapDiscoveryExpiresAt(value: unknown): string | null | undefined {
    if (value === null) {
        return null;
    }
    if (typeof value === 'string') {
        return value;
    }
    return undefined;
}

export function mapDiscoveryListMeta(response: Record<string, unknown>): DiscoveryListMeta {
    return {
        period_id: typeof response.period_id === 'string' ? response.period_id : undefined,
        expires_at: mapDiscoveryExpiresAt(response.expires_at),
        refresh_in_seconds: response.refresh_in_seconds != null
            ? Math.max(0, Number(response.refresh_in_seconds))
            : undefined,
        page_size: response.page_size != null ? Number(response.page_size) : undefined,
        next_page_coins: response.next_page_coins != null
            ? Number(response.next_page_coins)
            : undefined,
        max_unlocked_page: response.max_unlocked_page != null
            ? Number(response.max_unlocked_page)
            : undefined,
        ranking_profile_name: response.ranking_profile_name === null
            ? null
            : (typeof response.ranking_profile_name === 'string'
                ? response.ranking_profile_name
                : undefined),
        exhausted: Boolean(response.exhausted),
        filters: mapDiscoveryFilters(response.filters),
    };
}

export function mapDiscoveryPage(
    response: Record<string, unknown>,
): {
    users: UserListItem[];
    meta: PaginatedMeta;
    period_id?: string;
    expires_at?: string | null;
    exhausted: boolean;
    filters: DiscoveryFilters | null;
} {
    const items = Array.isArray(response.items) ? response.items : extractListItems(response);
    const currentPage = Math.max(1, Number(response.page ?? 1));
    const perPage = Math.max(1, Number(response.page_size ?? (items.length || 1)));
    const hasMore = Boolean(response.has_more);
    const users = items.map((item) => {
        const row = (item && typeof item === 'object' ? item : {}) as Record<string, unknown>;
        const profile = mapCoreProfile(row) as UserListItem;
        profile.user_id = Number(profile.user_id || row.id || 0);
        return profile;
    });

    return {
        users,
        meta: {
            current_page: currentPage,
            last_page: hasMore ? currentPage + 1 : currentPage,
            per_page: perPage,
            total: hasMore
                ? currentPage * perPage + 1
                : (currentPage - 1) * perPage + users.length,
            has_more: hasMore,
        },
        period_id: typeof response.period_id === 'string' ? response.period_id : undefined,
        expires_at: mapDiscoveryExpiresAt(response.expires_at),
        exhausted: Boolean(response.exhausted),
        filters: mapDiscoveryFilters(response.filters),
    };
}

function mapPlanRef(raw: unknown): SubscriptionPlanRef | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const code = String(row.code ?? '').trim();
    const name = String(row.name ?? '').trim();
    if (!code && !name) {
        return null;
    }
    return {
        id: Number(row.id || 0) || undefined,
        code: code || 'unknown',
        name: name || code || '—',
        description: row.description == null ? null : String(row.description),
        is_free_tier: Boolean(row.is_free_tier),
        is_active: typeof row.is_active === 'boolean' ? row.is_active : undefined,
        sort_order: Number(row.sort_order ?? 0),
    };
}

export function mapPlanSubscriptionSnapshot(raw: unknown): PlanSubscriptionSnapshot | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const plan = mapPlanRef(row.plan);
    if (!plan) {
        return null;
    }
    return {
        plan,
        starts_at: row.starts_at == null ? null : String(row.starts_at),
        ends_at: row.ends_at == null ? null : String(row.ends_at),
        source: row.source == null ? null : String(row.source),
        status: row.status == null ? null : String(row.status),
        duration: row.duration == null ? null : String(row.duration),
    };
}

function mapEntitlement(raw: unknown): PlanEntitlement | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const access = String(row.access ?? '').trim();
    if (!access) {
        return null;
    }
    return {
        access,
        quota_limit: row.quota_limit == null ? null : Number(row.quota_limit),
        quota_period: row.quota_period == null ? null : String(row.quota_period),
        limits_by_gender: (row.limits_by_gender && typeof row.limits_by_gender === 'object'
            ? row.limits_by_gender
            : null) as Record<string, number> | null,
    };
}

export function mapPlanEntitlements(raw: unknown): PlanEntitlementsMap {
    if (!raw || typeof raw !== 'object') {
        return {};
    }
    const out: PlanEntitlementsMap = {};
    for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
        const mapped = mapEntitlement(value);
        if (mapped) {
            out[key] = mapped;
        }
    }
    return out;
}

export function mapRemainingQuotas(raw: unknown): PlanRemainingQuotas {
    if (!raw || typeof raw !== 'object') {
        return {};
    }
    const out: PlanRemainingQuotas = {};
    for (const [key, value] of Object.entries(raw as Record<string, unknown>)) {
        if (value === null) {
            out[key] = null;
        } else if (typeof value === 'number' && Number.isFinite(value)) {
            out[key] = value;
        } else if (typeof value === 'string' && value !== '' && Number.isFinite(Number(value))) {
            out[key] = Number(value);
        }
    }
    return out;
}

function mapPlanPrice(raw: unknown): PlanPrice | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const id = Number(row.id ?? 0);
    if (id <= 0) {
        return null;
    }
    return {
        id,
        duration: String(row.duration ?? ''),
        discount_type: String(row.discount_type ?? 'none'),
        discount_value: row.discount_value == null ? null : Number(row.discount_value),
        discount_percent: row.discount_percent == null ? null : Number(row.discount_percent),
        base_price_irr: row.base_price_irr == null ? null : Number(row.base_price_irr),
        discount_amount_irr: row.discount_amount_irr == null ? null : Number(row.discount_amount_irr),
        price_irr: row.price_irr == null ? null : Number(row.price_irr),
        is_purchasable: Boolean(row.is_purchasable),
        is_active: row.is_active == null ? true : Boolean(row.is_active),
        sort_order: Number(row.sort_order ?? 0),
    };
}

export function mapSubscriptionPlan(raw: unknown): SubscriptionPlan | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const id = Number(row.id ?? 0);
    if (id <= 0) {
        return null;
    }
    const prices = Array.isArray(row.prices)
        ? row.prices.map(mapPlanPrice).filter((p): p is PlanPrice => p != null)
        : [];
    return {
        id,
        code: String(row.code ?? ''),
        name: String(row.name ?? ''),
        description: row.description == null ? null : String(row.description),
        is_free_tier: Boolean(row.is_free_tier),
        is_active: row.is_active == null ? true : Boolean(row.is_active),
        sort_order: Number(row.sort_order ?? 0),
        prices,
        entitlements: mapPlanEntitlements(row.entitlements),
    };
}

export function mapSubscriptionPlans(response: unknown): { plans: SubscriptionPlan[] } {
    const items = Array.isArray(response)
        ? response
        : (response && typeof response === 'object'
            ? extractListItems(response)
            : []);
    const plans = items
        .map(mapSubscriptionPlan)
        .filter((p): p is SubscriptionPlan => p != null)
        .filter((p) => !p.is_free_tier);
    return { plans };
}

export function mapPlansMe(response: unknown): PlanMeSnapshot {
    const raw = (response && typeof response === 'object'
        ? response
        : {}) as Record<string, unknown>;
    return {
        subscription: mapPlanSubscriptionSnapshot(raw.subscription),
        scheduled: mapPlanSubscriptionSnapshot(raw.scheduled),
        entitlements: mapPlanEntitlements(raw.entitlements),
        remaining_quotas: mapRemainingQuotas(raw.remaining_quotas),
    };
}

export function mapBlockedUsers(response: unknown): { users: UserListItem[]; meta: PaginatedMeta } {
    const items = extractListItems(response);
    const users = items.map((item) => {
        const row = (item && typeof item === 'object' ? item : {}) as Record<string, unknown>;
        const profile = mapCoreProfile(row) as UserListItem;
        profile.user_id = Number(profile.user_id || row.user_id || row.id || 0);
        const blockedAt = row.blocked_at;
        if (typeof blockedAt === 'string' && blockedAt) {
            profile.blocked_at = blockedAt;
        }
        return profile;
    });
    return {
        users,
        meta: {
            current_page: 1,
            last_page: 1,
            total: users.length,
            per_page: users.length || 20,
        },
    };
}

function chatProductLineLabel(productLine: string): string {
    switch (productLine.toLowerCase()) {
        case 'directrequest':
            return 'درخواست';
        case 'directchat':
            return 'پیام مستقیم';
        case 'randommatch':
            return 'چت تصادفی';
        case 'anonymouslink':
            return 'پیام ناشناس';
        default:
            return 'چت';
    }
}

export function mapChatSession(item: Record<string, unknown>): ChatSessionItem {
    const partner = (item.partner && typeof item.partner === 'object'
        ? item.partner
        : {}) as Record<string, unknown>;
    let displayName = String(partner.display_name ?? '').trim();
    const visibility = String(partner.visibility ?? 'revealed').toLowerCase();
    const partnerUserId = Number(partner.id ?? partner.user_id ?? 0);
    if (!displayName && visibility === 'anonymous') {
        displayName = 'ناشناس';
    } else if (!displayName) {
        displayName = 'هم‌صحبت';
    }

    return {
        session_id: Number(item.session_id ?? item.id ?? 0),
        product_line: String(item.product_line ?? '').toLowerCase(),
        product_line_label: chatProductLineLabel(String(item.product_line ?? '')),
        status: typeof item.status === 'string' ? item.status : undefined,
        ended_at: (item.ended_at as string | null | undefined) ?? null,
        last_message_id: item.last_message_id != null ? Number(item.last_message_id) : null,
        last_message_preview: String(item.last_message_preview ?? ''),
        last_message_at: (item.last_message_at as string | null | undefined) ?? null,
        is_active: Boolean(item.is_active),
        is_pinned: Boolean(item.is_pinned),
        is_muted: Boolean(item.is_muted),
        unread_count: Number(item.unread_count ?? 0),
        last_message_is_mine: Boolean(item.last_message_is_mine),
        unmatched: Boolean(item.unmatched),
        unmatched_at: (item.unmatched_at as string | null | undefined) ?? null,
        partner: {
            user_id: partnerUserId > 0 ? partnerUserId : null,
            display_name: displayName,
            visibility,
            initial: displayName.slice(0, 1) || '؟',
            account_status: typeof partner.account_status === 'string'
                ? partner.account_status
                : undefined,
        },
    };
}

export function mapChatSessionsResponse(response: unknown): {
    sessions: ChatSessionItem[];
    meta: PaginatedMeta;
} {
    const items = extractListItems(response);
    const sessions = items.map((item) =>
        mapChatSession((item && typeof item === 'object' ? item : {}) as Record<string, unknown>),
    );
    const metaObj = (response && typeof response === 'object' && (response as { meta?: unknown }).meta
        && typeof (response as { meta: unknown }).meta === 'object'
        ? (response as { meta: Record<string, unknown> }).meta
        : {}) as Record<string, unknown>;

    return {
        sessions,
        meta: {
            current_page: Number(metaObj.current_page ?? 1),
            last_page: Number(metaObj.last_page ?? 1),
            per_page: Number(metaObj.per_page ?? (sessions.length || 20)),
            total: Number(metaObj.total ?? sessions.length),
        },
    };
}

function chatRequestStatusLabel(status: string, direction: 'incoming' | 'outgoing'): string {
    switch (status) {
        case 'pending':
            return direction === 'incoming' ? 'درخواست دریافتی' : 'در انتظار پاسخ';
        case 'waiting':
            return 'در صف اتصال';
        case 'accepted':
            return 'پذیرفته شده';
        case 'rejected':
            return 'رد شده';
        case 'cancelled':
            return 'لغو شده';
        case 'expired':
            return 'منقضی شده';
        default:
            return '—';
    }
}

function isChatRequestActionable(status: string, direction: 'incoming' | 'outgoing'): boolean {
    if (status === 'pending') return true;
    return status === 'waiting' && direction === 'incoming';
}

function canCancelChatRequest(status: string, direction: 'incoming' | 'outgoing'): boolean {
    if (status === 'waiting') return true;
    return status === 'pending' && direction === 'outgoing';
}

export function chatRequestDirection(
    request: Record<string, unknown>,
    viewerUserId: number,
): 'incoming' | 'outgoing' {
    const role = String(request.role ?? '').toLowerCase();
    if (role === 'recipient' || role === 'receiver') return 'incoming';
    if (role === 'sender' || role === 'initiator') return 'outgoing';
    const initiatorId = Number(request.initiator_id ?? 0);
    return initiatorId === viewerUserId ? 'outgoing' : 'incoming';
}

export function mapChatRequest(
    request: Record<string, unknown>,
    direction: 'incoming' | 'outgoing',
    viewerUserId = 0,
): ChatRequestRef {
    const status = String(request.status ?? 'pending').toLowerCase();
    let counterpartyRaw = request.counterparty ?? request.partner;
    if (!counterpartyRaw || typeof counterpartyRaw !== 'object') {
        const initiatorId = Number(request.initiator_id ?? 0);
        const recipientId = Number(request.recipient_id ?? 0);
        const targetId = initiatorId === viewerUserId ? recipientId : initiatorId;
        counterpartyRaw = { user_id: targetId, id: targetId, display_name: 'کاربر' };
    }

    const mapped: ChatRequestRef = {
        id: Number(request.id ?? 0),
        status,
        status_label: chatRequestStatusLabel(status, direction),
        direction,
        is_actionable: isChatRequestActionable(status, direction),
        can_cancel: canCancelChatRequest(status, direction),
        counterparty: mapCoreProfile(counterpartyRaw as Record<string, unknown>),
    };

    if (request.accept_cost != null) {
        mapped.accept_cost = Math.max(0, Number(request.accept_cost));
    }

    return mapped;
}

export function mapChatRequestsList(
    response: unknown,
    direction: 'incoming' | 'outgoing',
    viewerUserId = 0,
    page = 1,
    perPage = 20,
): { requests: ChatRequestRef[]; meta: PaginatedMeta } {
    const all = extractListItems(response).map((item) =>
        mapChatRequest(
            (item && typeof item === 'object' ? item : {}) as Record<string, unknown>,
            direction,
            viewerUserId,
        ),
    );
    const start = Math.max(0, (page - 1) * perPage);
    const requests = all.slice(start, start + perPage);
    const lastPage = Math.max(1, Math.ceil(all.length / perPage) || 1);

    return {
        requests,
        meta: {
            current_page: page,
            last_page: lastPage,
            per_page: perPage,
            total: all.length,
        },
    };
}

/** Enrich request counterparties via GET /profile/{id} (best-effort). */
export async function enrichChatRequestCounterparties(
    requests: ChatRequestRef[],
): Promise<ChatRequestRef[]> {
    const missingIds = [
        ...new Set(
            requests
                .filter((r) => {
                    const id = Number(r.counterparty?.user_id ?? 0);
                    if (id <= 0) return false;
                    const name = r.counterparty?.display_name?.trim() || '';
                    return !name || name === 'کاربر' || !r.counterparty?.avatar_url;
                })
                .map((r) => Number(r.counterparty!.user_id)),
        ),
    ];

    if (missingIds.length === 0) {
        return requests;
    }

    const profiles = await Promise.all(
        missingIds.map(async (id) => {
            try {
                const raw = await apiGet<Record<string, unknown>>(`/profile/${id}`);
                return [id, mapCoreProfile(raw, id)] as const;
            } catch {
                return [id, null] as const;
            }
        }),
    );
    const byId = new Map(profiles.filter(([, p]) => p).map(([id, p]) => [id, p!]));

    return requests.map((request) => {
        const id = Number(request.counterparty?.user_id ?? 0);
        const enriched = byId.get(id);
        if (!enriched) {
            return request;
        }
        return { ...request, counterparty: enriched };
    });
}

const REFERRAL_MILESTONE_KEYS = new Set(['pro', 'plus', 'ultra']);

function mapReferralMilestoneKey(raw: unknown): 'pro' | 'plus' | 'ultra' {
    const key = String(raw ?? '').toLowerCase();
    if (REFERRAL_MILESTONE_KEYS.has(key)) {
        return key as 'pro' | 'plus' | 'ultra';
    }
    return 'pro';
}

function mapReferralNextMilestone(raw: unknown): ReferralRewardsSummary['next_milestone'] {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const milestoneKey = mapReferralMilestoneKey(row.milestone_key ?? row.plan_code);
    return {
        milestone_key: milestoneKey,
        plan_code: mapReferralMilestoneKey(row.plan_code ?? milestoneKey),
        threshold: Math.max(0, Number(row.threshold ?? 0) || 0),
        remaining: Math.max(0, Number(row.remaining ?? 0) || 0),
    };
}

function mapReferralMilestoneItem(raw: unknown): ReferralRewardsSummary['milestones'][number] {
    const row = (raw && typeof raw === 'object' ? raw : {}) as Record<string, unknown>;
    const milestoneKey = mapReferralMilestoneKey(row.milestone_key ?? row.plan_code);
    return {
        milestone_key: milestoneKey,
        threshold: Math.max(0, Number(row.threshold ?? 0) || 0),
        plan_code: mapReferralMilestoneKey(row.plan_code ?? milestoneKey),
        duration: String(row.duration ?? '1_month'),
        claimed: Boolean(row.claimed),
        granted: Boolean(row.granted),
        claimed_at: typeof row.claimed_at === 'string' ? row.claimed_at : null,
    };
}

export function mapReferralRewards(response: Record<string, unknown>): ReferralRewardsSummary {
    const milestonesRaw = Array.isArray(response.milestones) ? response.milestones : [];
    return {
        qualified_count: Math.max(0, Number(response.qualified_count ?? 0) || 0),
        program_started_at:
            typeof response.program_started_at === 'string' ? response.program_started_at : null,
        milestones: milestonesRaw.map(mapReferralMilestoneItem),
        next_milestone: mapReferralNextMilestone(response.next_milestone),
    };
}

export function mapReferralHubPreview(
    code: ReferralCode,
    summary: ReferralRewardsSummary,
): ReferralHubPreview {
    return {
        referral_code: code.referral_code,
        share_url: code.share_url,
        share_urls: code.share_urls,
        qualified_count: summary.qualified_count,
        next_milestone: summary.next_milestone,
    };
}

export function mapLocationList(response: unknown, key: 'provinces' | 'cities'): {
    provinces?: Array<{ id?: number; name_en: string; name_fa: string }>;
    cities?: Array<{ id?: number; name_en: string; name_fa: string }>;
} {
    const items = extractListItems(response).map((item) => {
        const row = (item && typeof item === 'object' ? item : {}) as Record<string, unknown>;
        return {
            id: Number(row.id || 0) || undefined,
            name_fa: String(row.name_fa ?? row.name ?? ''),
            name_en: String(row.name_en ?? row.slug ?? ''),
        };
    });
    return { [key]: items };
}

/** Core `GET /miniapp/bootstrap` payload (contract 7.0.0 slim). */
export interface MiniappBootstrapPayload {
    profile?: Record<string, unknown>;
    subscription?: unknown;
    scheduled?: unknown;
    entitlements?: unknown;
    remaining_quotas?: unknown;
    likes?: { received_count?: number };
    profile_views?: { received_count?: number };
    realtime?: RealtimeConfig;
}

export function isOnboardingCompletedFromBootstrapProfile(
    profile: Record<string, unknown> | undefined,
): boolean {
    return profile?.onboarding_completed === true;
}

/**
 * Map Core `GET /miniapp/bootstrap` into the Mini App `BootstrapData` shape.
 * Bootstrap profile is home-summary only — load GET /profile for edit/tag-restart.
 * Queue / verification status are not in bootstrap; hydrate via dedicated endpoints.
 */
export function mapMiniappBootstrap(raw: MiniappBootstrapPayload): BootstrapData {
    const profileRaw = raw.profile ?? {};
    const profile = mapCoreProfile(profileRaw);

    const likesReceivedCount = Math.max(0, Number(raw.likes?.received_count ?? 0));
    const profileViewsReceivedCount = Math.max(0, Number(raw.profile_views?.received_count ?? 0));

    const data: BootstrapData = {
        profile,
        profile_complete: Boolean(profile.is_complete),
        random_search_incomplete_profile_ack: getRandomSearchIncompleteAck(),
        has_active_chat: false,
        in_queue: false,
        active_chat_partner_id: null,
        pending_incoming_requests: 0,
        waiting_requests_count: 0,
        likes_received_count: likesReceivedCount,
        profile_views_received_count: profileViewsReceivedCount,
        subscription: mapPlanSubscriptionSnapshot(raw.subscription),
        scheduled: mapPlanSubscriptionSnapshot(raw.scheduled),
        entitlements: mapPlanEntitlements(raw.entitlements),
        remaining_quotas: mapRemainingQuotas(raw.remaining_quotas),
        max_profile_photos: 6,
        primary_face_ready: Boolean(profile.primary_face_ready),
    };

    // Prefer slim profile flags from Core. Omit when unknown — never invent false
    // (that wiped auth-set beta on every cold start).
    if (typeof profile.is_beta === 'boolean') {
        data.is_beta = profile.is_beta;
    } else if (typeof profileRaw.is_beta === 'boolean') {
        data.is_beta = profileRaw.is_beta;
    }
    if (typeof profile.is_admin === 'boolean') {
        data.is_admin = profile.is_admin;
    } else if (typeof profileRaw.is_admin === 'boolean') {
        data.is_admin = profileRaw.is_admin;
    }

    return data;
}

/**
 * Cold-start + refresh via parallel WS bootstrap slices (contract 5.0.0 / 7.0.0).
 * Queues until Echo user channel is ready — never calls retired HTTP bootstrap.
 */
export async function fetchBootstrap(): Promise<BootstrapData> {
    const raw = await fetchMiniappBootstrapRaw();
    return mapMiniappBootstrap(raw);
}

export type FetchMiniappBootstrapOptions = {
    /** Called once per finished WS bootstrap slice (success path). */
    onSliceDone?: () => void;
};

/** Raw bootstrap via WS slices — used by the onboarding gate (includes realtime). */
export async function fetchMiniappBootstrapRaw(
    options?: FetchMiniappBootstrapOptions,
): Promise<MiniappBootstrapPayload> {
    const { bootstrapSliceRequest } = await import('@/features/chat/realtime/fetch');
    const onSliceDone = options?.onSliceDone;

    async function trackSlice<T>(promise: Promise<T>): Promise<T> {
        const result = await promise;
        onSliceDone?.();
        return result;
    }

    const [profile, subscriptionSlice, entitlements, remaining_quotas, likes, realtime] = await Promise.all([
        trackSlice(bootstrapSliceRequest<Record<string, unknown>>('profile')),
        trackSlice(bootstrapSliceRequest<unknown>('subscription')),
        trackSlice(bootstrapSliceRequest<unknown>('entitlements')),
        trackSlice(bootstrapSliceRequest<unknown>('remaining_quotas')),
        trackSlice(bootstrapSliceRequest<{ received_count?: number }>('likes')),
        trackSlice(bootstrapSliceRequest<RealtimeConfig>('realtime')),
    ]);

    // Subscription slice may be the snapshot itself, or `{ subscription, scheduled }`.
    let subscription: unknown = subscriptionSlice;
    let scheduled: unknown = null;
    if (subscriptionSlice && typeof subscriptionSlice === 'object') {
        const row = subscriptionSlice as Record<string, unknown>;
        if (row.subscription != null) {
            subscription = row.subscription;
            scheduled = row.scheduled ?? null;
        } else if (row.plan != null) {
            subscription = subscriptionSlice;
            scheduled = row.scheduled ?? null;
        }
    }

    return {
        profile,
        subscription,
        scheduled,
        entitlements,
        remaining_quotas,
        likes,
        // Optional 6.9.0 slice — do NOT await in Promise.all. Unknown/unsupported
        // `client-bootstrap-profile_views` retries forever in bootstrapSliceRequest
        // and would block cold-start login. Counts hydrate via probeProfileViewsFeature.
        profile_views: { received_count: 0 },
        realtime,
    };
}
