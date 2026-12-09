import { apiGet, apiPut } from '@/platform/api/client';
import {
    jalaliPartsToGregorianDate,
    mapCoreProfile,
    mapLocationList,
    toCoreGender,
} from '@/platform/api/coreMappers';
import { LOCATION_PROVINCES } from '@/platform/api/endpoints';
import type { ProfileMoreInfoOptions, Province, UserProfile } from '@/platform/api/types';
import { invalidateOwnProfileView, putProfileViewCache } from '@/platform/lib/profileViewCache';
import { validateDisplayName } from '@/platform/lib/displayName';
import { isLookingForValue, normalizeLookingFor } from '@/platform/lib/lookingFor';
import {
    MORE_INFO_OPTIONS_FALLBACK,
    normalizeMoreInfoOptions,
} from '@/platform/lib/moreInfoOptions';
import {
    clampJalaliDay,
    defaultJalaliBirthParts,
    isValidBirthParts,
    todayJalali,
    type JalaliBirthParts,
} from '@/features/onboarding/helpers';
import {
    cloneEditPhotoEntries,
    computePhotoDiff,
    photoOrdersEqual,
    photosDirty,
    profilePhotosToEditEntries,
    revokeEditPhotoPreviews,
    sortEditPhotosForDisplay,
    type EditPhotoEntry,
} from '../helpers/photoEditHelpers';
import {
    getBirthDateInput,
    getDefaultAvatarUrl,
} from '../helpers';
import {
    buildProfileFillItems,
    profileFillProgressFromItems,
} from '../helpers/profileFillProgress';
import { applyProfilePhotoCacheBust } from '../helpers/profilePhotos';
import {
    deleteProfilePhoto,
    fetchProfilePhotos,
    reorderProfilePhotos,
    setProfilePrimaryPhoto,
    uploadPrimaryProfilePhoto,
    uploadProfilePhotos,
} from './profilePhotoController';
import { useStrangerStore, type EditTextBaseline, type ExtendedProfile } from '../state/strangerStore';
import { showScreen } from './navigationController';
import { applyOwnCachedProfile, fetchOwnProfile } from './profileController';
import { maybeShowProfileCompleteCelebration } from './profileCompletionCelebrationController';
import { loadUsersPage } from './usersController';

function maybeCelebrateProfileCompletion(wasComplete: boolean): boolean {
    const nowComplete = useStrangerStore.getState().profileComplete;
    return maybeShowProfileCompleteCelebration(wasComplete, nowComplete);
}

const LOCATION_API = LOCATION_PROVINCES.replace('/provinces', '');

interface SaveProfileResponse {
    profile?: UserProfile;
    profile_complete?: boolean;
}

const BIO_MAX_LENGTH = 300;
const HEIGHT_BOUNDS = { min: 100, max: 250 } as const;

function resolveBirthPartsFromProfile(profile: UserProfile): JalaliBirthParts {
    const year = profile.birth_year;
    const month = profile.birth_month;
    const day = profile.birth_day;
    if (
        typeof year === 'number' && year > 0
        && typeof month === 'number' && month > 0
        && typeof day === 'number' && day > 0
    ) {
        return {
            year,
            month,
            day: clampJalaliDay(year, month, day),
        };
    }

    if (profile.age != null && profile.age >= 0) {
        const today = todayJalali();
        const birthYear = today.year - profile.age;
        return {
            year: birthYear,
            month: today.month,
            day: clampJalaliDay(birthYear, today.month, today.day),
        };
    }

    return defaultJalaliBirthParts();
}

function birthPartsFromForm(editForm: {
    birth_year: number;
    birth_month: number;
    birth_day: number;
}): JalaliBirthParts | null {
    if (editForm.birth_year <= 0 || editForm.birth_month <= 0 || editForm.birth_day <= 0) {
        return null;
    }
    return {
        year: editForm.birth_year,
        month: editForm.birth_month,
        day: editForm.birth_day,
    };
}

function resolveHeightFromProfile(profile: UserProfile): string {
    if (profile.height != null && profile.height >= 0) {
        return String(profile.height);
    }

    return '';
}

function parseHeightInput(value: string): number | null {
    const lib = getBirthDateInput();
    const digits = lib?.toAsciiDigits ? lib.toAsciiDigits(value) : value;
    const height = parseInt(digits.replace(/\D/g, ''), 10);

    if (Number.isNaN(height)) {
        return null;
    }

    return height;
}

function isHeightAllowed(height: number): boolean {
    return height >= HEIGHT_BOUNDS.min && height <= HEIGHT_BOUNDS.max;
}

function buildTextBaselineFromForm(): EditTextBaseline {
    const { editForm } = useStrangerStore.getState();

    return {
        display_name: editForm.display_name,
        bio: editForm.bio,
        birth_year: editForm.birth_year,
        birth_month: editForm.birth_month,
        birth_day: editForm.birth_day,
        height: editForm.height,
        gender: editForm.gender,
        looking_for: editForm.looking_for,
        province: editForm.province,
        city: editForm.city,
    };
}

function textDirty(baseline: EditTextBaseline | null): boolean {
    if (!baseline) {
        return true;
    }

    const current = buildTextBaselineFromForm();
    const ownTagsDirty = useStrangerStore.getState().editForm.ownTagsDirty;

    return current.display_name !== baseline.display_name
        || current.bio !== baseline.bio
        || current.birth_year !== baseline.birth_year
        || current.birth_month !== baseline.birth_month
        || current.birth_day !== baseline.birth_day
        || current.province !== baseline.province
        || current.city !== baseline.city
        || ownTagsDirty;
}

function buildProfileUpdatePayload(): Record<string, unknown> {
    const store = useStrangerStore.getState();
    const { editForm } = store;
    const payload: Record<string, unknown> = {
        display_name: editForm.display_name.trim(),
        bio: editForm.bio.trim(),
    };

    // gender is set once (GenderModal) and is not editable on this screen.
    // height / looking_for / more_info / name / bio / birth_date save immediately.

    const parts = birthPartsFromForm(editForm);
    if (parts && isValidBirthParts(parts)) {
        payload.birth_date = jalaliPartsToGregorianDate(parts.year, parts.month, parts.day);
    }

    const province = store.provinces.find((p) => p.name_en === editForm.province);
    if (province?.id) {
        payload.province_id = province.id;
    }

    const city = store.cities.find((c) => c.name_en === editForm.city);
    if (city?.id) {
        payload.city_id = city.id;
    }

    if (editForm.ownTagsDirty && editForm.own_tag_ids.length > 0) {
        payload.own_tag_ids = [...editForm.own_tag_ids];
    }

    return payload;
}

async function syncPhotoChanges(
    baseline: EditPhotoEntry[],
    current: EditPhotoEntry[],
): Promise<UserProfile['photos']> {
    const diff = computePhotoDiff(baseline, current);
    const desiredEntries = sortEditPhotosForDisplay(current);
    let latestPhotos: UserProfile['photos'] = [];
    const idByClientId = new Map<string, number>();
    let knownIds = new Set(
        baseline
            .filter((entry): entry is Extract<EditPhotoEntry, { kind: 'existing' }> => entry.kind === 'existing')
            .map((entry) => entry.id),
    );

    for (const photoId of diff.deletes) {
        const response = await deleteProfilePhoto(photoId);
        latestPhotos = response.photos || [];
        knownIds = new Set(latestPhotos.map((photo) => photo.id));
    }

    for (const upload of diff.uploads) {
        const beforeIds = new Set(knownIds);
        const response = upload.isPrimary
            ? await uploadPrimaryProfilePhoto(upload.file)
            : await uploadProfilePhotos([upload.file]);
        latestPhotos = response.photos || [];

        const newPhoto = latestPhotos.find((photo) => !beforeIds.has(photo.id));
        if (newPhoto) {
            idByClientId.set(upload.clientId, newPhoto.id);
        }

        knownIds = new Set(latestPhotos.map((photo) => photo.id));
    }

    const desiredOrder: number[] = [];
    for (const entry of desiredEntries) {
        if (entry.kind === 'existing') {
            desiredOrder.push(entry.id);
            continue;
        }

        const uploadedId = idByClientId.get(entry.clientId);
        if (uploadedId != null) {
            desiredOrder.push(uploadedId);
        }
    }

    if (latestPhotos.length === 0 && desiredOrder.length > 0) {
        const gallery = await fetchProfilePhotos();
        latestPhotos = gallery.photos || [];
    }

    const serverOrder = [...latestPhotos]
        .sort((a, b) => a.sort_order - b.sort_order)
        .map((photo) => photo.id);

    const needsReorder = desiredOrder.length > 0
        && desiredOrder.length === serverOrder.length
        && !photoOrdersEqual(desiredOrder, serverOrder);

    if (needsReorder) {
        const response = await reorderProfilePhotos(desiredOrder);
        latestPhotos = response.photos || [];
    }

    const first = desiredEntries[0];
    const resolvedPrimaryId = first?.kind === 'existing'
        ? first.id
        : (first?.kind === 'pending' ? (idByClientId.get(first.clientId) ?? null) : null);

    const serverPrimaryId = latestPhotos.find((photo) => photo.is_primary)?.id ?? null;

    if (resolvedPrimaryId && resolvedPrimaryId !== serverPrimaryId) {
        const response = await setProfilePrimaryPhoto(resolvedPrimaryId);
        latestPhotos = response.photos || [];
    }

    return latestPhotos;
}

export async function loadProvinces(): Promise<void> {
    const store = useStrangerStore.getState();
    const raw = await apiGet<unknown>('/provinces', LOCATION_API);
    const data = mapLocationList(raw, 'provinces');
    store.setProvinces((data.provinces || []) as Province[]);
}

export async function loadCitiesForProvinceSlug(provinceSlug: string): Promise<void> {
    const store = useStrangerStore.getState();
    const province = store.provinces.find((p) => p.name_en === provinceSlug);

    if (!province?.id) {
        store.setCities([]);
        return;
    }

    await loadCitiesForProvinceId(province.id);
}

export async function loadCitiesForProvinceId(provinceId: number): Promise<void> {
    const store = useStrangerStore.getState();
    if (!Number.isFinite(provinceId) || provinceId <= 0) {
        store.setCities([]);
        return;
    }

    store.setCitiesLoading(true);
    try {
        const raw = await apiGet<unknown>(`/cities?province_id=${provinceId}`, LOCATION_API);
        const data = mapLocationList(raw, 'cities');
        store.setCities((data.cities || []) as Province[]);
    } finally {
        store.setCitiesLoading(false);
    }
}

export async function syncEditFormFromProfile(profile: UserProfile | null): Promise<void> {
    const store = useStrangerStore.getState();
    const formProfile = profile || {};
    const primaryPhoto = formProfile.photos?.find((photo) => photo.is_primary) || formProfile.photos?.[0];
    const birth = resolveBirthPartsFromProfile(formProfile);

    store.setEditForm({
        display_name: formProfile.display_name || '',
        bio: formProfile.bio || '',
        birth_year: birth.year,
        birth_month: birth.month,
        birth_day: birth.day,
        height: resolveHeightFromProfile(formProfile),
        gender: formProfile.gender || '',
        looking_for: normalizeLookingFor(formProfile.looking_for) ?? '',
        province: formProfile.province?.name_en || '',
        city: formProfile.city?.name_en || '',
        avatarPreview: primaryPhoto?.url || formProfile.avatar_url || getDefaultAvatarUrl(formProfile.gender),
        own_tag_ids: (formProfile.own_tags || []).map((tag) => tag.id),
        own_tags_preview: (formProfile.own_tags || []).map((tag) => ({
            id: tag.id,
            name: tag.name,
            category: tag.category,
        })),
        ownTagsDirty: false,
    });

    if (formProfile.province?.name_en) {
        await loadCitiesForProvinceSlug(formProfile.province.name_en);
    } else {
        store.setCities([]);
    }
}

async function loadEditPhotos(): Promise<void> {
    const store = useStrangerStore.getState();
    const gallery = await fetchProfilePhotos();
    const entries = profilePhotosToEditEntries(gallery.photos || []);

    if (gallery.max_profile_photos) {
        store.setMaxProfilePhotos(gallery.max_profile_photos);
    }

    store.setEditPhotos(entries);
    store.setEditPhotosBaseline(cloneEditPhotoEntries(entries));
    if (typeof gallery.primary_face_ready === 'boolean') {
        store.setPrimaryFaceReady(gallery.primary_face_ready);
    }
}

export async function openEditProfile(): Promise<void> {
    const store = useStrangerStore.getState();
    store.setEditLoading(true);
    store.setEditFieldErrors({});
    showScreen('edit');
    try {
        if (store.provinces.length === 0) {
            await loadProvinces();
        }
        // Slim bootstrap (3.0.0) omits edit fields — load full own ProfileResource.
        const ownProfile = await fetchOwnProfile();
        applyOwnCachedProfile(ownProfile);
        await syncEditFormFromProfile(ownProfile);
        await loadEditPhotos();
        store.setEditTextBaseline(buildTextBaselineFromForm());
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا در بارگذاری اطلاعات پروفایل.', 'error');
    } finally {
        store.setEditLoading(false);
    }
}

export function validateEditForm(): boolean {
    const store = useStrangerStore.getState();
    const { editForm, cachedProfile, editPhotos, profileComplete } = store;
    const verified = Boolean(cachedProfile?.is_verified);
    const errors: Record<string, boolean> = {};
    let ok = true;

    // Display name: min 3, max 64, Persian/English letters only.
    if (!validateDisplayName(editForm.display_name).ok) {
        errors.edit_display_name = true;
        ok = false;
    }

    if (!isLookingForValue(editForm.looking_for)) {
        errors.edit_looking_for = true;
        ok = false;
    }

    if (!profileComplete) {
        if (!editForm.bio.trim()) {
            errors.edit_bio = true;
            ok = false;
        }
        if (editPhotos.length === 0) {
            errors.edit_photos = true;
            ok = false;
        }
        const height = parseHeightInput(editForm.height);
        if (height === null || !isHeightAllowed(height)) {
            errors.edit_height = true;
            ok = false;
        }
        if (editForm.own_tags_preview.length === 0 && editForm.own_tag_ids.length === 0) {
            errors.edit_own_tags = true;
            ok = false;
        }
    }

    if (editForm.bio.length > BIO_MAX_LENGTH) {
        errors.edit_bio = true;
        ok = false;
    }

    if (!verified) {
        if (!editForm.gender) {
            errors.edit_gender = true;
            ok = false;
        }
        if (!editForm.province) {
            errors.edit_province = true;
            ok = false;
        }
        if (!editForm.city) {
            errors.edit_city = true;
            ok = false;
        }

        const parts = birthPartsFromForm(editForm);
        if (!parts || !isValidBirthParts(parts)) {
            errors.edit_birth_date = true;
            ok = false;
        }
    }

    if (profileComplete) {
        const heightTrimmed = editForm.height.trim();
        if (heightTrimmed !== '') {
            const height = parseHeightInput(editForm.height);
            if (height === null || !isHeightAllowed(height)) {
                errors.edit_height = true;
                ok = false;
            }
        }
    }

    store.setEditFieldErrors(errors);
    return ok;
}

export type EditTouchField =
    | 'edit_display_name'
    | 'edit_bio'
    | 'edit_birth_date'
    | 'edit_height'
    | 'edit_gender'
    | 'edit_looking_for'
    | 'edit_province'
    | 'edit_city'
    | 'edit_photos'
    | 'edit_own_tags';

function patchFieldError(field: EditTouchField, invalid: boolean): void {
    const store = useStrangerStore.getState();
    const next = { ...store.editFieldErrors };
    if (invalid) {
        next[field] = true;
    } else {
        delete next[field];
    }
    store.setEditFieldErrors(next);
}

function isEditFieldInvalid(field: EditTouchField): boolean {
    const store = useStrangerStore.getState();
    const { editForm, cachedProfile, editPhotos, profileComplete } = store;
    const verified = Boolean(cachedProfile?.is_verified);

    switch (field) {
        case 'edit_display_name':
            return !validateDisplayName(editForm.display_name).ok;
        case 'edit_bio':
            if (editForm.bio.length > BIO_MAX_LENGTH) {
                return true;
            }
            return !profileComplete && !editForm.bio.trim();
        case 'edit_birth_date':
            if (verified) {
                return false;
            }
            {
                const parts = birthPartsFromForm(editForm);
                return !parts || !isValidBirthParts(parts);
            }
        case 'edit_height': {
            const heightTrimmed = editForm.height.trim();
            if (!profileComplete && heightTrimmed === '') {
                return true;
            }
            if (heightTrimmed === '') {
                return false;
            }
            const height = parseHeightInput(editForm.height);
            return height === null || !isHeightAllowed(height);
        }
        case 'edit_gender':
            return !verified && !editForm.gender;
        case 'edit_looking_for':
            return !isLookingForValue(editForm.looking_for);
        case 'edit_province':
            return !verified && !editForm.province;
        case 'edit_city':
            return !verified && !editForm.city;
        case 'edit_photos':
            return !profileComplete && editPhotos.length === 0;
        case 'edit_own_tags':
            return !profileComplete
                && editForm.own_tags_preview.length === 0
                && editForm.own_tag_ids.length === 0;
        default:
            return false;
    }
}

/** Soft client-side error after blur — no backend call. */
export function touchEditField(field: EditTouchField): void {
    patchFieldError(field, isEditFieldInvalid(field));
}

/** Clear error as soon as the field becomes valid while typing. */
export function refreshEditFieldError(field: EditTouchField): void {
    const store = useStrangerStore.getState();
    if (!store.editFieldErrors[field]) {
        return;
    }
    patchFieldError(field, isEditFieldInvalid(field));
}

export interface CompletionChecklistItem {
    id: string;
    label: string;
    done: boolean;
    required: boolean;
    /** CSS selector inside the edit form for scroll-into-view. */
    scrollSelector: string;
}

function parseHeightFromEditForm(height: string): number | null {
    const trimmed = height.trim();
    if (!trimmed) {
        return null;
    }
    return parseHeightInput(trimmed);
}

/**
 * Full fill checklist for edit-profile progress % — every fillable slot,
 * including each own-tag category and more_info fields.
 */
export function getCompletionChecklist(): CompletionChecklistItem[] {
    const store = useStrangerStore.getState();
    const { editForm, cachedProfile, editPhotos } = store;
    const verified = Boolean(cachedProfile?.is_verified);
    const birthParts = birthPartsFromForm(editForm);

    return buildProfileFillItems({
        verified,
        hasPhotos: editPhotos.length > 0,
        displayName: editForm.display_name,
        bio: editForm.bio,
        lookingFor: editForm.looking_for,
        height: parseHeightFromEditForm(editForm.height),
        birthReady: Boolean(birthParts && isValidBirthParts(birthParts)),
        gender: editForm.gender,
        hasLocation: Boolean(editForm.province && editForm.city),
        ownTags: editForm.own_tags_preview,
        moreInfo: cachedProfile?.more_info,
    });
}

/**
 * Save / «تکمیل پروفایل» readiness: required fields + ≥1 own tag.
 * Optional more_info / per-category tags affect the % only.
 */
export function isCompletionFormReady(): boolean {
    const store = useStrangerStore.getState();
    const items = getCompletionChecklist();
    const hasAnyOwnTag = store.editForm.own_tags_preview.length > 0
        || store.editForm.own_tag_ids.length > 0;
    return profileFillProgressFromItems(items, { hasAnyOwnTag }).requiredDone;
}

export async function saveEditProfile(): Promise<void> {
    const store = useStrangerStore.getState();

    if (!validateEditForm()) {
        store.showToast('لطفاً همه فیلدها را درست پر کنید.', 'warning');
        return;
    }

    const photoChangesPending = photosDirty(store.editPhotosBaseline, store.editPhotos);
    const profileChangesPending = textDirty(store.editTextBaseline);
    const wasComplete = store.profileComplete;

    if (!photoChangesPending && !profileChangesPending) {
        store.showToast('تغییری برای ذخیره وجود ندارد.', 'info');
        return;
    }

    store.setEditSaving(true);
    try {
        let saved: SaveProfileResponse | null = null;
        let syncedPhotos: UserProfile['photos'] | null = null;

        if (photoChangesPending) {
            syncedPhotos = await syncPhotoChanges(store.editPhotosBaseline, store.editPhotos);
            if (store.cachedProfile) {
                const primary = syncedPhotos?.find((photo) => photo.is_primary) || syncedPhotos?.[0];
                store.setCachedProfile({
                    ...store.cachedProfile,
                    photos: syncedPhotos,
                    avatar_url: primary?.url || store.cachedProfile.avatar_url,
                    has_custom_avatar: Boolean(syncedPhotos?.length),
                });
            }

            revokeEditPhotoPreviews(store.editPhotos);
            const refreshedEntries = profilePhotosToEditEntries(syncedPhotos || []);
            store.setEditPhotos(refreshedEntries);
            store.setEditPhotosBaseline(cloneEditPhotoEntries(refreshedEntries));
        }

        if (profileChangesPending) {
            const raw = await apiPut<Record<string, unknown>>('/profile', buildProfileUpdatePayload());
            const profile = mapCoreProfile(raw);
            saved = {
                profile,
                profile_complete: profile.is_complete,
            };
        } else if (photoChangesPending) {
            saved = { profile: store.cachedProfile || undefined };
        }

        // Re-fetch own profile so hub / single profile leave the edit flow with
        // authoritative fields; merge local photo sync when Core lags.
        let nextProfile = saved?.profile ?? store.cachedProfile ?? null;
        try {
            const fresh = await fetchOwnProfile();
            nextProfile = fresh;
            if (photoChangesPending && syncedPhotos && syncedPhotos.length > 0) {
                const primary = syncedPhotos.find((photo) => photo.is_primary) || syncedPhotos[0];
                nextProfile = {
                    ...fresh,
                    photos: syncedPhotos,
                    avatar_url: primary?.url || fresh.avatar_url,
                    has_custom_avatar: true,
                };
            }
        } catch {
            // Keep the locally saved profile if refresh fails.
        }

        if (nextProfile && photoChangesPending) {
            nextProfile = applyProfilePhotoCacheBust(nextProfile);
        }

        if (nextProfile) {
            const userId = nextProfile.user_id;
            applyOwnCachedProfile(nextProfile);
            // Keep the full profile page in sync — it reads `currentProfile`, not `cachedProfile`.
            store.setCurrentProfile(nextProfile as ExtendedProfile);
            if (userId) {
                invalidateOwnProfileView(userId);
                putProfileViewCache(userId, nextProfile);
            }
            await syncEditFormFromProfile(nextProfile);
        }

        if (saved?.profile_complete !== undefined) {
            store.setProfileComplete(Boolean(saved.profile_complete));
        } else {
            store.syncProfileCompleteFromCache();
        }

        store.setEditTextBaseline(buildTextBaselineFromForm());

        await loadUsersPage(false, { skipCache: true });

        const justCompleted = !wasComplete && useStrangerStore.getState().profileComplete;

        if (justCompleted) {
            try {
                const { refreshBootstrapState } = await import('./bootstrapController');
                await refreshBootstrapState();
            } catch {
                // Bootstrap refresh is best-effort after completion.
            }
            if (!maybeCelebrateProfileCompletion(wasComplete)) {
                store.showToast('پروفایل ذخیره شد.', 'success');
            }
        } else {
            store.showToast('پروفایل به‌روز شد.', 'success');
        }

        store.setActiveBottomTab('profile');
        showScreen('users');
    } catch (err) {
        const message = formatOwnTagsSaveError(err);
        store.showToast(message, 'error');
    } finally {
        store.setEditSaving(false);
    }
}

function formatOwnTagsSaveError(err: unknown): string {
    const code =
        (err && typeof err === 'object' && 'code' in err && typeof (err as { code?: unknown }).code === 'string'
            ? (err as { code: string }).code
            : null)
        || (err && typeof err === 'object' && 'data' in err && (err as { data?: unknown }).data
            && typeof (err as { data: unknown }).data === 'object'
            && typeof ((err as { data: Record<string, unknown> }).data).code === 'string'
            ? String(((err as { data: Record<string, unknown> }).data).code)
            : null);

    if (code === 'profile.own_tags_max_exceeded') {
        return 'تعداد ویژگی‌های انتخاب‌شده بیشتر از حد مجاز است.';
    }
    if (code === 'profile.own_tags_invalid') {
        return 'یکی از ویژگی‌های انتخاب‌شده معتبر نیست.';
    }
    if (code === 'profile.own_tags_group_invalid') {
        const root = err && typeof err === 'object' ? (err as Record<string, unknown>) : null;
        const data = root && root.data && typeof root.data === 'object'
            ? (root.data as Record<string, unknown>)
            : null;
        const paramsRaw = (root && root.params && typeof root.params === 'object'
            ? root.params
            : null)
            || (data && data.params && typeof data.params === 'object'
                ? data.params
                : null);
        const groupName = paramsRaw
            ? String((paramsRaw as Record<string, unknown>).group ?? '').trim()
            : '';
        if (groupName) {
            return `انتخاب «${groupName}» معتبر نیست. لطفاً این بخش را اصلاح کن.`;
        }
        return 'یکی از بخش‌های ظاهر به‌درستی انتخاب نشده است.';
    }

    return err instanceof Error ? err.message : 'خطا';
}

export async function saveGender(gender: string): Promise<void> {
    const store = useStrangerStore.getState();
    const raw = await apiPut<Record<string, unknown>>('/profile', { gender: toCoreGender(gender) });
    const profile = mapCoreProfile(raw);
    applyOwnCachedProfile(profile);
    store.setCurrentProfile(profile as ExtendedProfile);
    if (profile.user_id) {
        invalidateOwnProfileView(profile.user_id);
        putProfileViewCache(profile.user_id, profile);
    }
}

/** Lightweight hub bio save — does not open the full edit screen. */
export async function saveProfileBio(bio: string): Promise<void> {
    const trimmed = bio.trim();
    if (!trimmed) {
        throw new Error('یه چیزی بنویس.');
    }
    if (trimmed.length > BIO_MAX_LENGTH) {
        throw new Error(`بایو حداکثر ${BIO_MAX_LENGTH.toLocaleString('fa-IR')} نویسه می‌تونه باشه`);
    }
    const store = useStrangerStore.getState();
    const wasComplete = store.profileComplete;
    const raw = await apiPut<Record<string, unknown>>('/profile', { bio: trimmed });
    const profile = mapCoreProfile(raw);
    applyOwnCachedProfile(profile);
    store.setCurrentProfile(profile as ExtendedProfile);
    if (profile.user_id) {
        invalidateOwnProfileView(profile.user_id);
        putProfileViewCache(profile.user_id, profile);
    }
    store.syncProfileCompleteFromCache();
    maybeCelebrateProfileCompletion(wasComplete);
}

function applyImmediateProfileSave(profile: UserProfile): void {
    const store = useStrangerStore.getState();
    const wasComplete = store.profileComplete;
    applyOwnCachedProfile(profile);
    store.setCurrentProfile(profile as ExtendedProfile);
    if (profile.user_id) {
        invalidateOwnProfileView(profile.user_id);
        putProfileViewCache(profile.user_id, profile);
    }

    const height = resolveHeightFromProfile(profile);
    const lookingFor = normalizeLookingFor(profile.looking_for) ?? '';
    store.setEditForm({
        height,
        looking_for: lookingFor,
    });

    const baseline = store.editTextBaseline;
    if (baseline) {
        store.setEditTextBaseline({
            ...baseline,
            height,
            looking_for: lookingFor,
        });
    }

    store.syncProfileCompleteFromCache();
    maybeCelebrateProfileCompletion(wasComplete);
}

function syncBasicFieldsAfterImmediateSave(profile: UserProfile): void {
    const store = useStrangerStore.getState();
    const birth = resolveBirthPartsFromProfile(profile);
    const displayName = profile.display_name || '';
    const bio = profile.bio || '';

    store.setEditForm({
        display_name: displayName,
        bio,
        birth_year: birth.year,
        birth_month: birth.month,
        birth_day: birth.day,
    });

    const baseline = store.editTextBaseline;
    if (baseline) {
        store.setEditTextBaseline({
            ...baseline,
            display_name: displayName,
            bio,
            birth_year: birth.year,
            birth_month: birth.month,
            birth_day: birth.day,
        });
    }
}

/**
 * Contract 7.2.0 catalog for education / exercise / drinking / smoking + text limits.
 * Prefer live Core response; fall back to documented FA catalog if RPC/HTTP fails.
 */
export async function fetchMoreInfoOptions(): Promise<ProfileMoreInfoOptions> {
    try {
        const raw = await apiGet<unknown>('/profile/more-info/options');
        return normalizeMoreInfoOptions(raw);
    } catch (err) {
        if (typeof console !== 'undefined') {
            console.warn('[more-info] options catalog failed; using contract fallback', err);
        }
        return MORE_INFO_OPTIONS_FALLBACK;
    }
}

export type MoreInfoEnumField = 'education' | 'exercise' | 'drinking' | 'smoking';
export type MoreInfoTextField = 'job' | 'field_of_study';

/** Single-field immediate save for more_info / height / looking_for. */
export async function saveProfilePartialField(
    patch: Record<string, unknown>,
): Promise<UserProfile> {
    const raw = await apiPut<Record<string, unknown>>('/profile', patch);
    // mapCoreProfile already applies contract 11.0.0 v2 guards on profile_completed.
    const profile = mapCoreProfile(raw);
    applyImmediateProfileSave(profile);
    return profile;
}

export async function saveMoreInfoEnumField(
    field: MoreInfoEnumField,
    value: string | null,
): Promise<UserProfile> {
    return saveProfilePartialField({ [field]: value });
}

export async function saveMoreInfoTextField(
    field: MoreInfoTextField,
    value: string | null,
): Promise<UserProfile> {
    return saveProfilePartialField({ [field]: value });
}

export async function saveLookingForImmediate(value: string): Promise<UserProfile> {
    if (!isLookingForValue(value)) {
        throw new Error('گزینه معتبر نیست.');
    }
    return saveProfilePartialField({ looking_for: value });
}

export async function saveHeightImmediate(value: string | null): Promise<UserProfile> {
    if (value == null || value.trim() === '') {
        return saveProfilePartialField({ height: null });
    }
    const height = parseHeightInput(value);
    if (height === null || !isHeightAllowed(height)) {
        throw new Error('قد باید بین ۱۰۰ تا ۲۵۰ سانتی‌متر باشد.');
    }
    return saveProfilePartialField({ height });
}

function isBasicFieldUnchanged(
    field: 'display_name' | 'bio' | 'birth_date',
    value: { display_name?: string; bio?: string; parts?: JalaliBirthParts },
): boolean {
    const baseline = useStrangerStore.getState().editTextBaseline;
    if (!baseline) {
        return false;
    }
    if (field === 'display_name') {
        return baseline.display_name === (value.display_name ?? '');
    }
    if (field === 'bio') {
        return baseline.bio === (value.bio ?? '');
    }
    const parts = value.parts;
    if (!parts) {
        return false;
    }
    return baseline.birth_year === parts.year
        && baseline.birth_month === parts.month
        && baseline.birth_day === parts.day;
}

/** Immediate save for display name — skips request when unchanged / invalid. */
export async function saveDisplayNameImmediate(raw: string): Promise<UserProfile | null> {
    const trimmed = raw.trim();
    const validation = validateDisplayName(trimmed);
    if (!validation.ok) {
        throw new Error(validation.message);
    }
    if (isBasicFieldUnchanged('display_name', { display_name: trimmed })) {
        return null;
    }
    const profile = await saveProfilePartialField({ display_name: trimmed });
    syncBasicFieldsAfterImmediateSave(profile);
    return profile;
}

/** Immediate save for bio — empty only allowed when profile already complete. */
export async function saveBioImmediate(raw: string): Promise<UserProfile | null> {
    const trimmed = raw.trim();
    if (trimmed.length > BIO_MAX_LENGTH) {
        throw new Error(`بایو حداکثر ${BIO_MAX_LENGTH.toLocaleString('fa-IR')} نویسه می‌تونه باشه`);
    }
    const store = useStrangerStore.getState();
    if (!trimmed && !store.profileComplete) {
        throw new Error('یه چیزی درباره خودت بنویس.');
    }
    if (isBasicFieldUnchanged('bio', { bio: trimmed })) {
        return null;
    }
    const profile = await saveProfilePartialField({ bio: trimmed });
    syncBasicFieldsAfterImmediateSave(profile);
    return profile;
}

/** Immediate save for birth date — used when the birthday picker closes. */
export async function saveBirthDateImmediate(parts: JalaliBirthParts): Promise<UserProfile | null> {
    if (!isValidBirthParts(parts)) {
        throw new Error('سن باید بین ۱۶ تا ۸۰ باشد.');
    }
    if (isBasicFieldUnchanged('birth_date', { parts })) {
        return null;
    }
    const profile = await saveProfilePartialField({
        birth_date: jalaliPartsToGregorianDate(parts.year, parts.month, parts.day),
    });
    syncBasicFieldsAfterImmediateSave(profile);
    return profile;
}

function syncLocationAfterImmediateSave(profile: UserProfile): void {
    const store = useStrangerStore.getState();
    const province = profile.province?.name_en || '';
    const city = profile.city?.name_en || '';
    store.setEditForm({ province, city });

    const baseline = store.editTextBaseline;
    if (baseline) {
        store.setEditTextBaseline({
            ...baseline,
            province,
            city,
        });
    }
}

/** Province + city together — used by the location-section save button. */
export async function saveLocationImmediate(): Promise<UserProfile | null> {
    const store = useStrangerStore.getState();
    const { editForm, provinces, cities, editTextBaseline } = store;

    if (!editForm.province) {
        patchFieldError('edit_province', true);
        throw new Error('استان را انتخاب کن.');
    }
    if (!editForm.city) {
        patchFieldError('edit_city', true);
        throw new Error('شهر را انتخاب کن.');
    }

    if (
        editTextBaseline
        && editTextBaseline.province === editForm.province
        && editTextBaseline.city === editForm.city
    ) {
        return null;
    }

    const province = provinces.find((p) => p.name_en === editForm.province);
    const city = cities.find((c) => c.name_en === editForm.city);
    if (!province?.id || !city?.id) {
        throw new Error('استان یا شهر معتبر نیست.');
    }

    const profile = await saveProfilePartialField({
        province_id: province.id,
        city_id: city.id,
    });
    syncLocationAfterImmediateSave(profile);
    refreshEditFieldError('edit_province');
    refreshEditFieldError('edit_city');
    return profile;
}

function applyPhotoGalleryToEditState(
    photos: UserProfile['photos'],
    primaryFaceReady?: boolean,
): void {
    const store = useStrangerStore.getState();
    const busted = applyProfilePhotoCacheBust({ photos: photos || [] });
    const latest = busted.photos || photos || [];
    const entries = profilePhotosToEditEntries(latest);

    revokeEditPhotoPreviews(store.editPhotos);
    store.setEditPhotos(entries);
    store.setEditPhotosBaseline(cloneEditPhotoEntries(entries));

    const ready = typeof primaryFaceReady === 'boolean'
        ? primaryFaceReady
        : Boolean(latest.find((photo) => photo.is_primary && photo.face_detected !== false));
    store.setPrimaryFaceReady(ready);

    if (store.cachedProfile) {
        const primary = latest.find((photo) => photo.is_primary) || null;
        store.setCachedProfile({
            ...store.cachedProfile,
            photos: latest,
            avatar_url: primary?.url || store.cachedProfile.avatar_url,
            has_custom_avatar: Boolean(latest.length),
            primary_face_ready: ready,
        });
    }

    refreshEditFieldError('edit_photos');
}

/**
 * Upload a photo immediately. Primary slot uses POST /profile/photos/primary
 * (face-gated). Secondary slots use POST /profile/photos (no face gate).
 */
export async function uploadEditPhotoImmediate(
    file: File,
    options: { asPrimary?: boolean; replaceExistingId?: number | null } = {},
): Promise<void> {
    const asPrimary = options.asPrimary === true;
    const replaceId = options.replaceExistingId ?? null;

    const response = asPrimary
        ? await uploadPrimaryProfilePhoto(file)
        : await uploadProfilePhotos([file]);
    let latest = response.photos || [];
    let ready = response.primary_face_ready;

    if (replaceId != null && !asPrimary) {
        const deleted = await deleteProfilePhoto(replaceId);
        latest = deleted.photos || latest;
        ready = deleted.primary_face_ready ?? ready;
    }

    applyPhotoGalleryToEditState(latest, ready);
}

/** Delete a photo slot immediately. */
export async function deleteEditPhotoImmediate(slotIndex: number): Promise<void> {
    const store = useStrangerStore.getState();
    const photos = sortEditPhotosForDisplay(store.editPhotos);
    const target = photos[slotIndex];

    if (!target || target.kind !== 'existing') {
        return;
    }
    if (target.isPrimary) {
        throw new Error('عکس اصلی را نمی‌توان حذف کرد؛ باید جایگزین شود.');
    }
    if (photos.length <= 1) {
        throw new Error('حداقل یک عکس لازم است.');
    }

    const response = await deleteProfilePhoto(target.id);
    applyPhotoGalleryToEditState(response.photos || [], response.primary_face_ready);
}

/** Immediate own-tags PUT used when the tags wizard finishes. */
export async function saveOwnTagsImmediate(ownTagIds: number[]): Promise<UserProfile> {
    if (ownTagIds.length === 0) {
        throw new Error('حداقل یک ویژگی انتخاب کن.');
    }
    const profile = await saveProfilePartialField({ own_tag_ids: [...ownTagIds] });
    const store = useStrangerStore.getState();
    store.setEditForm({
        own_tag_ids: (profile.own_tags || []).map((tag) => tag.id),
        own_tags_preview: (profile.own_tags || []).map((tag) => ({
            id: tag.id,
            name: tag.name,
            category: tag.category,
        })),
        ownTagsDirty: false,
    });
    refreshEditFieldError('edit_own_tags');
    return profile;
}

export function parseEditHeightInput(value: string): number | null {
    return parseHeightInput(value);
}

export function isEditHeightAllowed(height: number): boolean {
    return isHeightAllowed(height);
}

export { BIO_MAX_LENGTH, HEIGHT_BOUNDS, formatOwnTagsSaveError };
