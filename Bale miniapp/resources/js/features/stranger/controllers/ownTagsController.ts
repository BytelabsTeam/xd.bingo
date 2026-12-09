import { apiGet } from '@/platform/api/client';
import type { OwnTag, OwnTagGroup, OwnTagsCatalogResponse } from '@/platform/api/types';
import {
    formatOwnTagsSaveError,
    refreshEditFieldError,
    saveOwnTagsImmediate,
} from '@/features/stranger/controllers/editProfileController';
import {
    countSelectedInCategory,
    filterGroupsForGender,
    findGroupForTag,
    mapOwnTagGroups,
    mapOwnTagRow,
    validateAppearanceSelection,
} from '@/features/stranger/helpers/ownTagsGroups';
import { useStrangerStore } from '../state/strangerStore';
import { goBack, showScreen } from './navigationController';

/** Max selectable tags per catalog category (Personality, Interests, …). */
export const OWN_TAGS_MAX_PER_CATEGORY = 5;

export const OWN_TAG_CATEGORY_LABELS: Record<string, string> = {
    Appearance: 'ظاهر',
    Personality: 'شخصیت',
    Habits: 'عادت‌ها',
    Lifestyle: 'سبک زندگی',
    Interests: 'علاقه‌مندی‌ها',
    Values: 'ارزش‌ها',
};

export const OWN_TAG_CATEGORY_HINTS: Record<string, string> = {
    Appearance: 'هر بخش را کامل کن؛ برای استایل می‌توانی تا ۳ مورد انتخاب کنی.',
    Personality: 'تا ۵ ویژگی که شخصیتت را بهتر نشان می‌دهد انتخاب کن.',
    Habits: 'تا ۵ عادت روزمره را مشخص کن.',
    Lifestyle: 'تا ۵ مورد از سبک زندگی‌ات را انتخاب کن.',
    Interests: 'تا ۵ علاقه‌مندی انتخاب کن.',
    Values: 'تا ۵ ارزش مهم برای خودت انتخاب کن.',
};

/** Canonical own-tag category order (edit profile + wizard fallback). */
export const OWN_TAG_CATEGORIES = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
] as const;

const DEFAULT_CATEGORIES = [...OWN_TAG_CATEGORIES];

export interface OwnTagsWizardState {
    categories: string[];
    stepIndex: number;
    selectedIds: number[];
    /** id → OwnTag for labels across categories */
    tagById: Record<number, OwnTag>;
    stepTags: OwnTag[];
    /** Filtered Appearance groups for the current member gender (empty on other steps). */
    stepGroups: OwnTagGroup[];
    /** All Appearance groups from catalog (pre-gender-filter) for selection rules. */
    appearanceGroups: OwnTagGroup[];
    loading: boolean;
    /** Max tags selectable in the current (non-Appearance-group) category. */
    maxPerCategory: number;
}

function emptyWizardState(): OwnTagsWizardState {
    return {
        categories: [...DEFAULT_CATEGORIES],
        stepIndex: 0,
        selectedIds: [],
        tagById: {},
        stepTags: [],
        stepGroups: [],
        appearanceGroups: [],
        loading: false,
        maxPerCategory: OWN_TAGS_MAX_PER_CATEGORY,
    };
}

let wizardState: OwnTagsWizardState = emptyWizardState();

interface CategoryCacheEntry {
    data: OwnTag[];
    groups: OwnTagGroup[];
}

/** Session cache of category → tags/groups (cleared each wizard open). */
const categoryCache = new Map<string, CategoryCacheEntry>();
/** In-flight category fetches so load + prefetch share one request. */
const categoryInFlight = new Map<string, Promise<OwnTagsCatalogResponse>>();

type WizardListener = () => void;
const listeners = new Set<WizardListener>();

function emit(): void {
    listeners.forEach((fn) => fn());
}

export function subscribeOwnTagsWizard(listener: WizardListener): () => void {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}

export function getOwnTagsWizardState(): OwnTagsWizardState {
    return wizardState;
}

function setWizard(patch: Partial<OwnTagsWizardState>): void {
    wizardState = { ...wizardState, ...patch };
    emit();
}

function clearCategoryCache(): void {
    categoryCache.clear();
    categoryInFlight.clear();
}

/** @internal Vitest only */
export function __resetOwnTagsWizardForTests(): void {
    clearCategoryCache();
    wizardState = emptyWizardState();
}

/** @internal Vitest only */
export function __getOwnTagsCategoryCacheSizeForTests(): number {
    return categoryCache.size;
}

function mergeTagsIntoById(tags: OwnTag[]): Record<number, OwnTag> {
    const tagById = { ...wizardState.tagById };
    for (const tag of tags) {
        tagById[tag.id] = tag;
    }
    return tagById;
}

function memberGender(): string {
    const store = useStrangerStore.getState();
    return store.editForm.gender || store.cachedProfile?.gender || '';
}

function visibleAppearanceGroups(groups: OwnTagGroup[]): OwnTagGroup[] {
    return filterGroupsForGender(groups, memberGender());
}

function collectGroupTags(groups: OwnTagGroup[]): OwnTag[] {
    const tags: OwnTag[] = [];
    for (const group of groups) {
        tags.push(...group.tags);
    }
    return tags;
}

function mapCatalog(raw: Record<string, unknown>): OwnTagsCatalogResponse {
    const dataRaw = Array.isArray(raw.data) ? raw.data : [];
    const data: OwnTag[] = [];
    for (const item of dataRaw) {
        if (!item || typeof item !== 'object') {
            continue;
        }
        const tag = mapOwnTagRow(item as Record<string, unknown>);
        if (tag) {
            data.push(tag);
        }
    }

    const categories = Array.isArray(raw.categories)
        ? raw.categories.map((c) => String(c)).filter(Boolean)
        : [];

    const groups = mapOwnTagGroups(raw.groups);

    return {
        data,
        // Legacy catalog field — selection UX uses OWN_TAGS_MAX_PER_CATEGORY per section.
        max_per_user: Math.max(
            1,
            Number(raw.max_per_user ?? OWN_TAGS_MAX_PER_CATEGORY) || OWN_TAGS_MAX_PER_CATEGORY,
        ),
        categories: categories.length > 0 ? categories : [...DEFAULT_CATEGORIES],
        groups: groups.length > 0 ? groups : undefined,
    };
}

export async function fetchOwnTagsCatalog(category?: string): Promise<OwnTagsCatalogResponse> {
    const path = category
        ? `/own-tags?category=${encodeURIComponent(category)}`
        : '/own-tags';
    const raw = await apiGet<Record<string, unknown>>(path);
    return mapCatalog(raw);
}

/**
 * Fetch a category catalog once; share the promise across load + prefetch.
 * Successful results are stored in categoryCache.
 */
function fetchCategoryCatalog(category: string): Promise<OwnTagsCatalogResponse> {
    const cached = categoryCache.get(category);
    if (cached) {
        return Promise.resolve({
            data: cached.data,
            groups: cached.groups.length > 0 ? cached.groups : undefined,
            max_per_user: wizardState.maxPerCategory,
            categories: wizardState.categories,
        });
    }

    const existing = categoryInFlight.get(category);
    if (existing) {
        return existing;
    }

    const promise = fetchOwnTagsCatalog(category)
        .then((catalog) => {
            categoryCache.set(category, {
                data: catalog.data,
                groups: catalog.groups ?? [],
            });
            return catalog;
        })
        .finally(() => {
            categoryInFlight.delete(category);
        });

    categoryInFlight.set(category, promise);
    return promise;
}

function prefetchNextCategory(): void {
    const { categories, stepIndex } = wizardState;
    const nextCategory = categories[stepIndex + 1];
    if (!nextCategory || categoryCache.has(nextCategory) || categoryInFlight.has(nextCategory)) {
        return;
    }

    void fetchCategoryCatalog(nextCategory)
        .then((catalog) => {
            setWizard({
                tagById: mergeTagsIntoById(catalog.data),
                maxPerCategory: OWN_TAGS_MAX_PER_CATEGORY,
            });
        })
        .catch(() => {
            // Silent — navigate can retry via loadStepTags.
        });
}

function applyStepCatalog(category: string, catalog: OwnTagsCatalogResponse): void {
    const groups = catalog.groups ?? [];
    const isAppearance = category === 'Appearance';
    const appearanceGroups = isAppearance
        ? groups
        : wizardState.appearanceGroups;
    const stepGroups = isAppearance ? visibleAppearanceGroups(appearanceGroups) : [];
    const stepTags = isAppearance && stepGroups.length > 0
        ? collectGroupTags(stepGroups)
        : catalog.data;

    const mergeSource = [
        ...catalog.data,
        ...collectGroupTags(appearanceGroups),
    ];

    setWizard({
        stepTags,
        stepGroups,
        appearanceGroups,
        tagById: mergeTagsIntoById(mergeSource),
        loading: false,
        maxPerCategory: OWN_TAGS_MAX_PER_CATEGORY,
    });
}

async function loadStepTags(category: string): Promise<void> {
    const cached = categoryCache.get(category);
    if (cached) {
        applyStepCatalog(category, {
            data: cached.data,
            groups: cached.groups.length > 0 ? cached.groups : undefined,
            max_per_user: wizardState.maxPerCategory,
            categories: wizardState.categories,
        });
        prefetchNextCategory();
        return;
    }

    setWizard({ loading: true });
    try {
        const catalog = await fetchCategoryCatalog(category);
        applyStepCatalog(category, catalog);
        prefetchNextCategory();
    } catch (err) {
        setWizard({ stepTags: [], stepGroups: [], loading: false });
        useStrangerStore.getState().showToast(
            err instanceof Error ? err.message : 'خطا در بارگذاری ویژگی‌ها',
            'error',
        );
    }
}

export type OpenOwnTagsWizardOptions = {
    /** Jump straight to this category step when present in the catalog. */
    startCategory?: string;
};

export async function openOwnTagsWizard(options?: OpenOwnTagsWizardOptions): Promise<void> {
    clearCategoryCache();

    const store = useStrangerStore.getState();
    const seedIds = [...store.editForm.own_tag_ids];
    const seedPreview = store.editForm.own_tags_preview;
    const tagById: Record<number, OwnTag> = {};
    for (const tag of seedPreview) {
        tagById[tag.id] = {
            id: tag.id,
            name: tag.name,
            category: tag.category || '',
            tag_id: tag.id,
        };
    }

    setWizard({
        ...emptyWizardState(),
        selectedIds: seedIds,
        tagById,
        loading: true,
    });

    showScreen('own-tags');

    try {
        const first = await fetchOwnTagsCatalog();
        const categories = first.categories.length > 0 ? first.categories : [...DEFAULT_CATEGORIES];
        const groups = first.groups ?? [];
        if (groups.length > 0) {
            categoryCache.set('Appearance', {
                data: first.data.filter((t) => t.category === 'Appearance' || t.group_slug),
                groups,
            });
        }
        const nextTagById = { ...tagById };
        for (const tag of first.data) {
            nextTagById[tag.id] = tag;
        }
        for (const tag of collectGroupTags(groups)) {
            nextTagById[tag.id] = tag;
        }

        const requested = options?.startCategory;
        const startIndex = requested
            ? Math.max(0, categories.indexOf(requested))
            : 0;

        setWizard({
            categories,
            stepIndex: startIndex,
            maxPerCategory: OWN_TAGS_MAX_PER_CATEGORY,
            tagById: nextTagById,
            appearanceGroups: groups,
        });
        const category = categories[startIndex] ?? categories[0];
        if (category) {
            await loadStepTags(category);
        } else {
            setWizard({ loading: false });
        }
    } catch (err) {
        setWizard({ loading: false });
        useStrangerStore.getState().showToast(
            err instanceof Error ? err.message : 'خطا در بارگذاری ویژگی‌ها',
            'error',
        );
        goBack();
    }
}

/**
 * Validate Appearance groups before leaving the step / finishing.
 * Returns true when OK (or no groups). Shows toast and returns false when invalid.
 */
export function ensureAppearanceSelectionValid(): boolean {
    const groups = visibleAppearanceGroups(wizardState.appearanceGroups);
    if (groups.length === 0) {
        return true;
    }
    const result = validateAppearanceSelection(groups, wizardState.selectedIds);
    if (result.ok) {
        return true;
    }
    const { group, selected } = result;
    const name = group.name;
    if (selected < group.min_selections || (group.is_required && selected < 1)) {
        useStrangerStore.getState().showToast(
            `لطفاً برای «${name}» یک گزینه انتخاب کن.`,
            'warning',
        );
    } else {
        useStrangerStore.getState().showToast(
            `برای «${name}» حداکثر ${group.max_selections.toLocaleString('fa-IR')} مورد می‌توانی انتخاب کنی.`,
            'warning',
        );
    }
    return false;
}

export async function goOwnTagsStep(delta: number): Promise<void> {
    const { categories, stepIndex } = wizardState;
    const next = stepIndex + delta;
    if (next < 0 || next >= categories.length) {
        return;
    }

    const currentCategory = categories[stepIndex];
    if (delta > 0 && currentCategory === 'Appearance' && !ensureAppearanceSelectionValid()) {
        return;
    }

    setWizard({ stepIndex: next });
    await loadStepTags(categories[next]);
}

export function toggleOwnTagSelection(tag: OwnTag): void {
    const selected = new Set(wizardState.selectedIds);
    const groups = visibleAppearanceGroups(wizardState.appearanceGroups);
    const group = findGroupForTag(groups, tag.id);

    if (group) {
        if (selected.has(tag.id)) {
            if (group.min_selections > 0 || group.is_required) {
                // Required / min>0 single: deselect only by picking another option.
                if (group.selection_mode === 'single') {
                    return;
                }
                const count = group.tags.reduce((n, t) => n + (selected.has(t.id) ? 1 : 0), 0);
                if (count <= group.min_selections || (group.is_required && count <= 1)) {
                    return;
                }
            }
            selected.delete(tag.id);
        } else if (group.selection_mode === 'single') {
            for (const sibling of group.tags) {
                selected.delete(sibling.id);
            }
            selected.add(tag.id);
        } else {
            const count = group.tags.reduce((n, t) => n + (selected.has(t.id) ? 1 : 0), 0);
            if (count >= group.max_selections) {
                useStrangerStore.getState().showToast(
                    `برای «${group.name}» حداکثر ${group.max_selections.toLocaleString('fa-IR')} مورد می‌توانی انتخاب کنی.`,
                    'warning',
                );
                return;
            }
            selected.add(tag.id);
        }
    } else if (selected.has(tag.id)) {
        selected.delete(tag.id);
    } else {
        const category = tag.category
            || wizardState.categories[wizardState.stepIndex]
            || '';
        const nextTagByIdPreview = { ...wizardState.tagById, [tag.id]: tag };
        const countInCategory = countSelectedInCategory(
            [...selected],
            category,
            nextTagByIdPreview,
        );
        if (countInCategory >= wizardState.maxPerCategory) {
            useStrangerStore.getState().showToast(
                `در این بخش حداکثر ${wizardState.maxPerCategory.toLocaleString('fa-IR')} ویژگی می‌توانی انتخاب کنی.`,
                'warning',
            );
            return;
        }
        selected.add(tag.id);
    }

    const nextTagById = { ...wizardState.tagById, [tag.id]: tag };
    setWizard({
        selectedIds: [...selected],
        tagById: nextTagById,
    });
}

/** Selected count for the current category step (non-Appearance-group chips). */
export function getCurrentCategorySelectedCount(): number {
    const category = wizardState.categories[wizardState.stepIndex] || '';
    return countSelectedInCategory(
        wizardState.selectedIds,
        category,
        wizardState.tagById,
    );
}

/**
 * Finish wizard: if 0 selections → leave server tags untouched.
 * If ≥1 → PUT own_tag_ids immediately and return to edit.
 */
export async function finishOwnTagsWizard(): Promise<void> {
    if (!ensureAppearanceSelectionValid()) {
        return;
    }

    const store = useStrangerStore.getState();
    const { selectedIds, tagById } = wizardState;

    if (selectedIds.length === 0) {
        const serverTags = store.cachedProfile?.own_tags ?? [];
        store.setEditForm({
            own_tag_ids: serverTags.map((t) => t.id),
            own_tags_preview: serverTags.map((t) => ({
                id: t.id,
                name: t.name,
                category: t.category,
            })),
            ownTagsDirty: false,
        });
        goBack();
        return;
    }

    const preview = selectedIds
        .map((id) => tagById[id])
        .filter(Boolean)
        .map((tag) => ({ id: tag.id, name: tag.name, category: tag.category }));

    store.setEditSaving(true);
    try {
        await saveOwnTagsImmediate(selectedIds);
        store.setEditForm({
            own_tag_ids: [...selectedIds],
            own_tags_preview: preview,
            ownTagsDirty: false,
        });
        refreshEditFieldError('edit_own_tags');
        store.showToast('ذخیره شد.', 'success');
        goBack();
    } catch (err) {
        store.showToast(formatOwnTagsSaveError(err), 'error');
    } finally {
        store.setEditSaving(false);
    }
}

export function categoryLabel(category: string): string {
    return OWN_TAG_CATEGORY_LABELS[category] || category;
}

export function categoryHint(category: string): string {
    return OWN_TAG_CATEGORY_HINTS[category] || 'ویژگی‌های این دسته را انتخاب کن.';
}
