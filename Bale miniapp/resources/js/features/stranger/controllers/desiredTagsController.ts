import { apiGet, apiPut } from '@/platform/api/client';
import { mapCoreProfile } from '@/platform/api/coreMappers';
import type { DesiredTagsPayload, OwnTag, OwnTagGroup, OwnTagsCatalogResponse } from '@/platform/api/types';
import { errorMessage } from '@/platform/errors/userError';
import {
    countSelectedInCategory,
    filterGroupsForPartnerGender,
    mapOwnTagGroups,
    mapOwnTagRow,
} from '@/features/stranger/helpers/ownTagsGroups';
import { useStrangerStore } from '../state/strangerStore';
import { goBack, setOverlayLeaveGuard, showScreen } from './navigationController';

export const DESIRED_TAG_CATEGORY_LABELS: Record<string, string> = {
    Appearance: 'ظاهر',
    Personality: 'شخصیت',
    Habits: 'عادت‌ها',
    Lifestyle: 'سبک زندگی',
    Interests: 'علاقه‌مندی‌ها',
    Values: 'ارزش‌ها',
};

export const DESIRED_TAG_CATEGORY_HINTS: Record<string, string> = {
    Appearance: 'چه ظاهری برات جذابه؟ هر بخش بی‌اهمیت رو خالی بذار.',
    Personality: 'چه شخصیتی برات می‌چسبه؟',
    Habits: 'چه عادتی در پارتنرت می‌پسندی؟',
    Lifestyle: 'با چه سبک زندگی‌ای حال می‌کنی؟',
    Interests: 'چه علاقه‌ای دوست داری مشترک باشه؟',
    Values: 'چه ارزش‌هایی برات خط قرمز یا جذابه؟',
};

const DEFAULT_CATEGORIES = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
] as const;

export type DesiredTagsConfirm = null | 'leave' | 'clear';

export interface DesiredTagsPageState {
    categories: string[];
    selectedIds: number[];
    savedIds: number[];
    tagById: Record<number, OwnTag>;
    sourceById: Record<number, string>;
    tagsByCategory: Record<string, OwnTag[]>;
    appearanceGroups: OwnTagGroup[];
    partnerGender: string | null;
    loading: boolean;
    saving: boolean;
    confirm: DesiredTagsConfirm;
}

function emptyPageState(): DesiredTagsPageState {
    return {
        categories: [...DEFAULT_CATEGORIES],
        selectedIds: [],
        savedIds: [],
        tagById: {},
        sourceById: {},
        tagsByCategory: {},
        appearanceGroups: [],
        partnerGender: null,
        loading: false,
        saving: false,
        confirm: null,
    };
}

let pageState: DesiredTagsPageState = emptyPageState();
let loadSeq = 0;

type PageListener = () => void;
const listeners = new Set<PageListener>();

function emit(): void {
    listeners.forEach((fn) => fn());
}

export function subscribeDesiredTagsPage(listener: PageListener): () => void {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
}

export function getDesiredTagsPageState(): DesiredTagsPageState {
    return pageState;
}

function setPage(patch: Partial<DesiredTagsPageState>): void {
    pageState = { ...pageState, ...patch };
    emit();
}

function sortedCopy(ids: number[]): number[] {
    return [...ids].sort((a, b) => a - b);
}

function sameIdSet(a: number[], b: number[]): boolean {
    if (a.length !== b.length) {
        return false;
    }
    const left = sortedCopy(a);
    const right = sortedCopy(b);
    return left.every((id, i) => id === right[i]);
}

export function isDesiredTagsDirty(): boolean {
    return !sameIdSet(pageState.selectedIds, pageState.savedIds);
}

export function isAiDesiredSource(source?: string | null): boolean {
    if (!source || source === 'UserOwn') {
        return false;
    }
    return true;
}

export function desiredCategoryLabel(category: string): string {
    return DESIRED_TAG_CATEGORY_LABELS[category] || category;
}

export function desiredCategoryHint(category: string): string {
    return DESIRED_TAG_CATEGORY_HINTS[category] || 'موارد این دسته را انتخاب کن.';
}

function visibleAppearanceGroups(groups = pageState.appearanceGroups): OwnTagGroup[] {
    return filterGroupsForPartnerGender(groups, pageState.partnerGender);
}

function collectGroupTags(groups: OwnTagGroup[]): OwnTag[] {
    const tags: OwnTag[] = [];
    for (const group of groups) {
        tags.push(...group.tags);
    }
    return tags;
}

function unwrapRecord(raw: Record<string, unknown>): Record<string, unknown> {
    const nested = raw.data;
    if (nested && typeof nested === 'object' && !Array.isArray(nested) && !('id' in nested)) {
        const inner = nested as Record<string, unknown>;
        if ('desired_tags' in inner || 'desired_own_tag_ids' in inner || 'groups' in inner || 'categories' in inner) {
            return { ...raw, ...inner };
        }
    }
    return raw;
}

function mapCatalog(rawInput: Record<string, unknown>): OwnTagsCatalogResponse {
    const raw = unwrapRecord(rawInput);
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
    const assignmentRaw = String(raw.assignment ?? '').trim();
    const partnerRaw = raw.partner_gender;
    const maxRaw = raw.max_per_user;

    return {
        data,
        max_per_user: maxRaw == null || maxRaw === '' ? null : Number(maxRaw) || null,
        categories: categories.length > 0 ? categories : [...DEFAULT_CATEGORIES],
        groups: groups.length > 0 ? groups : undefined,
        assignment: assignmentRaw === 'Desired' || assignmentRaw === 'desired' ? 'Desired' : 'Self',
        partner_gender:
            partnerRaw == null || partnerRaw === ''
                ? null
                : (String(partnerRaw) as 'Male' | 'Female'),
    };
}

function emptyDesiredPayload(): DesiredTagsPayload {
    return {
        desired_tags: [],
        desired_own_tag_ids: [],
        partner_gender: null,
        max_per_user: null,
    };
}

function payloadFromTags(tags: OwnTag[]): DesiredTagsPayload {
    return {
        desired_tags: tags,
        desired_own_tag_ids: tags.map((t) => t.id),
        partner_gender: null,
        max_per_user: null,
    };
}

function seedSelectedIds(payload: DesiredTagsPayload, fallback: number[] = []): number[] {
    if (payload.desired_own_tag_ids.length > 0) {
        return [...payload.desired_own_tag_ids];
    }
    if (payload.desired_tags.length > 0) {
        return payload.desired_tags.map((t) => t.id);
    }
    return [...fallback];
}

function mapDesiredPayload(rawInput: Record<string, unknown>): DesiredTagsPayload {
    const raw = unwrapRecord(rawInput);
    const listRaw = Array.isArray(raw.desired_tags) ? raw.desired_tags : [];
    const desired_tags: OwnTag[] = [];
    for (const item of listRaw) {
        if (!item || typeof item !== 'object') {
            continue;
        }
        const tag = mapOwnTagRow(item as Record<string, unknown>);
        if (tag) {
            desired_tags.push(tag);
        }
    }
    const idsRaw = raw.desired_own_tag_ids;
    const desired_own_tag_ids = Array.isArray(idsRaw)
        ? idsRaw.map((id) => Number(id)).filter((id) => Number.isFinite(id) && id > 0)
        : desired_tags.map((t) => t.id);
    const partnerRaw = raw.partner_gender;
    const maxRaw = raw.max_per_user;
    return {
        desired_tags,
        desired_own_tag_ids,
        partner_gender:
            partnerRaw == null || partnerRaw === ''
                ? null
                : (String(partnerRaw) as 'Male' | 'Female'),
        max_per_user: maxRaw == null || maxRaw === '' ? null : Number(maxRaw) || null,
    };
}

async function fetchCurrentDesired(): Promise<DesiredTagsPayload> {
    try {
        return mapDesiredPayload(await apiGet<Record<string, unknown>>('/profile/desired-tags'));
    } catch (dedicatedErr) {
        try {
            const raw = await apiGet<Record<string, unknown>>('/profile');
            return payloadFromTags(mapCoreProfile(raw).desired_tags ?? []);
        } catch {
            const cached = useStrangerStore.getState().cachedProfile?.desired_tags ?? [];
            if (cached.length > 0) {
                return payloadFromTags(cached);
            }
            toastError(dedicatedErr, 'خطا در بارگذاری ترجیحات');
            return emptyDesiredPayload();
        }
    }
}

async function fetchDesiredCatalog(category?: string): Promise<OwnTagsCatalogResponse> {
    const params = new URLSearchParams({ assignment: 'desired' });
    if (category) {
        params.set('category', category);
    }
    const raw = await apiGet<Record<string, unknown>>(`/own-tags?${params.toString()}`);
    return mapCatalog(raw);
}

function mergeTagMaps(
    tagById: Record<number, OwnTag>,
    sourceById: Record<number, string>,
    tags: OwnTag[],
): { tagById: Record<number, OwnTag>; sourceById: Record<number, string> } {
    const nextTags = { ...tagById };
    const nextSources = { ...sourceById };
    for (const tag of tags) {
        nextTags[tag.id] = { ...nextTags[tag.id], ...tag };
        if (tag.source) {
            nextSources[tag.id] = tag.source;
        }
    }
    return { tagById: nextTags, sourceById: nextSources };
}

function desiredTagsLeaveGuard(): boolean {
    if (useStrangerStore.getState().currentScreen !== 'desired-tags') {
        return true;
    }
    if (pageState.saving || !isDesiredTagsDirty()) {
        return true;
    }
    if (pageState.confirm !== 'leave') {
        setPage({ confirm: 'leave' });
    }
    return false;
}

function stillOnPage(seq: number): boolean {
    return seq === loadSeq && useStrangerStore.getState().currentScreen === 'desired-tags';
}

function toastError(err: unknown, fallback: string): void {
    useStrangerStore.getState().showToast(errorMessage(err, fallback), 'error');
}

/** @internal Vitest only */
export function __resetDesiredTagsPageForTests(): void {
    loadSeq += 1;
    pageState = emptyPageState();
    setOverlayLeaveGuard(null);
}

export async function openDesiredTagsPage(): Promise<void> {
    const seq = ++loadSeq;
    setOverlayLeaveGuard(desiredTagsLeaveGuard);
    setPage({
        ...emptyPageState(),
        loading: true,
    });
    showScreen('desired-tags');

    try {
        const [catalog, current] = await Promise.all([
            fetchDesiredCatalog(),
            fetchCurrentDesired(),
        ]);
        if (!stillOnPage(seq)) {
            return;
        }

        const categories = catalog.categories.length > 0
            ? catalog.categories
            : [...DEFAULT_CATEGORIES];
        const partnerGender = catalog.partner_gender ?? current.partner_gender ?? null;
        const appearanceGroups = catalog.groups ?? [];

        let tagById: Record<number, OwnTag> = {};
        let sourceById: Record<number, string> = {};
        const tagsByCategory: Record<string, OwnTag[]> = {};

        const merged = mergeTagMaps(tagById, sourceById, [
            ...catalog.data,
            ...collectGroupTags(appearanceGroups),
            ...current.desired_tags,
        ]);
        tagById = merged.tagById;
        sourceById = merged.sourceById;

        if (appearanceGroups.length > 0) {
            tagsByCategory.Appearance = collectGroupTags(
                filterGroupsForPartnerGender(appearanceGroups, partnerGender),
            );
        } else {
            tagsByCategory.Appearance = catalog.data.filter((t) => t.category === 'Appearance');
        }

        const catalogCategories = new Set(
            [...catalog.data, ...collectGroupTags(appearanceGroups)]
                .map((t) => t.category)
                .filter(Boolean),
        );
        const missing = categories.filter(
            (cat) => cat !== 'Appearance' && !catalogCategories.has(cat),
        );

        if (missing.length > 0) {
            const extras = await Promise.all(missing.map((cat) => fetchDesiredCatalog(cat)));
            if (!stillOnPage(seq)) {
                return;
            }
            for (const extra of extras) {
                const next = mergeTagMaps(tagById, sourceById, extra.data);
                tagById = next.tagById;
                sourceById = next.sourceById;
            }
        }

        for (const cat of categories) {
            if (cat === 'Appearance') {
                continue;
            }
            tagsByCategory[cat] = Object.values(tagById).filter((t) => t.category === cat);
        }

        const selectedIds = seedSelectedIds(current);

        setPage({
            categories,
            selectedIds,
            savedIds: [...selectedIds],
            tagById,
            sourceById,
            tagsByCategory,
            appearanceGroups,
            partnerGender,
            loading: false,
            confirm: null,
        });
    } catch (err) {
        if (!stillOnPage(seq)) {
            return;
        }
        setPage({ loading: false });
        toastError(err, 'خطا در بارگذاری ترجیحات');
        setOverlayLeaveGuard(null);
        goBack();
    }
}

export function visibleDesiredAppearanceGroups(): OwnTagGroup[] {
    return visibleAppearanceGroups();
}

export function toggleDesiredTagSelection(tag: OwnTag): void {
    const selected = new Set(pageState.selectedIds);
    if (selected.has(tag.id)) {
        selected.delete(tag.id);
    } else {
        selected.add(tag.id);
    }

    setPage({
        selectedIds: [...selected],
        tagById: { ...pageState.tagById, [tag.id]: tag },
        confirm: pageState.confirm === 'leave' ? null : pageState.confirm,
    });
}

export function getDesiredCategorySelectedCount(category: string): number {
    return countSelectedInCategory(
        pageState.selectedIds,
        category,
        pageState.tagById,
    );
}

export function requestClearDesiredTags(): void {
    if (pageState.selectedIds.length === 0 || pageState.saving) {
        return;
    }
    setPage({ confirm: 'clear' });
}

export function dismissDesiredTagsConfirm(): void {
    setPage({ confirm: null });
}

export function confirmClearDesiredTags(): void {
    setPage({
        selectedIds: [],
        confirm: null,
    });
}

export function requestCloseDesiredTags(): void {
    goBack();
}

export function discardDesiredTagsAndLeave(): void {
    setPage({
        selectedIds: [...pageState.savedIds],
        confirm: null,
    });
    goBack();
}

export async function saveDesiredTags(options?: { leave?: boolean }): Promise<boolean> {
    if (pageState.saving) {
        return false;
    }

    setPage({ saving: true, confirm: null });
    try {
        const raw = await apiPut<Record<string, unknown>>('/profile/desired-tags', {
            desired_own_tag_ids: [...pageState.selectedIds],
        });
        const payload = mapDesiredPayload(raw);
        const selectedIds = seedSelectedIds(payload, pageState.selectedIds);
        const merged = mergeTagMaps(pageState.tagById, {}, [
            ...payload.desired_tags,
            ...Object.values(pageState.tagById),
        ]);
        const sourceById: Record<number, string> = {};
        for (const id of selectedIds) {
            sourceById[id] = payload.desired_tags.find((t) => t.id === id)?.source || 'UserOwn';
        }

        const store = useStrangerStore.getState();
        if (store.cachedProfile) {
            store.setCachedProfile({
                ...store.cachedProfile,
                desired_tags: payload.desired_tags,
            });
        }

        setPage({
            selectedIds,
            savedIds: [...selectedIds],
            tagById: merged.tagById,
            sourceById,
            saving: false,
            partnerGender: payload.partner_gender ?? pageState.partnerGender,
        });
        useStrangerStore.getState().showToast('ترجیحات ذخیره شد', 'success');
        if (options?.leave) {
            goBack();
        }
        return true;
    } catch (err) {
        setPage({ saving: false });
        toastError(err, 'ذخیره ترجیحات نشد');
        return false;
    }
}

export async function saveDesiredTagsAndLeave(): Promise<void> {
    await saveDesiredTags({ leave: true });
}
