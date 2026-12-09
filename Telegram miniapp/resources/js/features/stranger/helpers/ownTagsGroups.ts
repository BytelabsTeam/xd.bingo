import type { OwnTag, OwnTagGroup } from '@/platform/api/types';
import { toCoreGender } from '@/platform/api/coreMappers';

export type AppearanceValidationResult =
    | { ok: true }
    | { ok: false; group: OwnTagGroup; selected: number };

function sortGroups(groups: OwnTagGroup[]): OwnTagGroup[] {
    return groups.slice().sort((a, b) => a.sort_order - b.sort_order);
}

/** Filter Appearance groups by member gender (Core Male/Female vs FE male/female). */
export function filterGroupsForGender(
    groups: OwnTagGroup[],
    gender: string | null | undefined,
): OwnTagGroup[] {
    const coreGender = gender ? toCoreGender(gender) : '';
    return sortGroups(
        groups.filter((group) => {
            const visible = group.visible_to_gender;
            if (visible == null || visible === '') {
                return true;
            }
            if (!coreGender) {
                return false;
            }
            return String(visible) === coreGender;
        }),
    );
}

/**
 * Desired Appearance uses partner gender (contract 6.6.0).
 * `null` / empty → show every group (Gender::Other).
 */
export function filterGroupsForPartnerGender(
    groups: OwnTagGroup[],
    partnerGender: string | null | undefined,
): OwnTagGroup[] {
    if (partnerGender == null || String(partnerGender).trim() === '') {
        return sortGroups(groups);
    }
    return filterGroupsForGender(groups, partnerGender);
}

/** All tag ids that belong to the given Appearance groups. */
export function appearanceGroupTagIds(groups: OwnTagGroup[]): Set<number> {
    const ids = new Set<number>();
    for (const group of groups) {
        for (const tag of group.tags) {
            ids.add(tag.id);
        }
    }
    return ids;
}

/** Count selected tags that are not part of Appearance groups (ungrouped free tags). */
export function countUngroupedSelected(
    selectedIds: number[],
    appearanceTagIds: Set<number>,
): number {
    let count = 0;
    for (const id of selectedIds) {
        if (!appearanceTagIds.has(id)) {
            count += 1;
        }
    }
    return count;
}

/** Count selected tags that belong to a single catalog category. */
export function countSelectedInCategory(
    selectedIds: number[],
    category: string,
    tagById: Record<number, { category?: string }>,
): number {
    if (!category) {
        return 0;
    }
    let count = 0;
    for (const id of selectedIds) {
        if (tagById[id]?.category === category) {
            count += 1;
        }
    }
    return count;
}

/** Find the group that owns a tag id, if any. */
export function findGroupForTag(groups: OwnTagGroup[], tagId: number): OwnTagGroup | undefined {
    return groups.find((group) => group.tags.some((tag) => tag.id === tagId));
}

/**
 * Validate selections against Appearance group rules.
 * Returns the first invalid group (too few or too many selections).
 */
export function validateAppearanceSelection(
    groups: OwnTagGroup[],
    selectedIds: number[],
): AppearanceValidationResult {
    const selected = new Set(selectedIds);
    for (const group of groups) {
        const count = group.tags.reduce((n, tag) => n + (selected.has(tag.id) ? 1 : 0), 0);
        const min = group.is_required
            ? Math.max(1, group.min_selections)
            : Math.max(0, group.min_selections);
        const max = Math.max(min, group.max_selections);
        if (count < min || count > max) {
            return { ok: false, group, selected: count };
        }
    }
    return { ok: true };
}

/** Map a raw catalog tag row (shared by flat data + nested group.tags). */
export function mapOwnTagRow(row: Record<string, unknown>, fallbackCategory = ''): OwnTag | null {
    const id = Number(row.id ?? 0);
    const name = String(row.name ?? '').trim();
    if (id <= 0 || !name) {
        return null;
    }
    const groupId = Number(row.group_id ?? 0);
    const groupSlug = typeof row.group_slug === 'string' ? row.group_slug.trim() : '';
    const sourceRaw = row.source;
    return {
        id,
        name,
        category: String(row.category ?? fallbackCategory),
        // Contract 6.0.0: static catalog — tag_id is a deprecated alias of id.
        tag_id: id,
        is_active: typeof row.is_active === 'boolean' ? row.is_active : undefined,
        sort_order: typeof row.sort_order === 'number' ? row.sort_order : undefined,
        group_id: groupId > 0 ? groupId : undefined,
        group_slug: groupSlug || undefined,
        source: typeof sourceRaw === 'string' && sourceRaw.trim() ? sourceRaw.trim() : undefined,
    };
}

export function mapOwnTagGroups(raw: unknown): OwnTagGroup[] {
    if (!Array.isArray(raw)) {
        return [];
    }
    const groups: OwnTagGroup[] = [];
    for (const item of raw) {
        if (!item || typeof item !== 'object') {
            continue;
        }
        const row = item as Record<string, unknown>;
        const slug = String(row.slug ?? '').trim();
        const name = String(row.name ?? '').trim();
        if (!slug || !name) {
            continue;
        }
        const modeRaw = String(row.selection_mode ?? 'single').toLowerCase();
        const selection_mode: 'single' | 'multi' = modeRaw === 'multi' ? 'multi' : 'single';
        const tagsRaw = Array.isArray(row.tags) ? row.tags : [];
        const tags: OwnTag[] = [];
        for (const tagItem of tagsRaw) {
            if (!tagItem || typeof tagItem !== 'object') {
                continue;
            }
            const tag = mapOwnTagRow(tagItem as Record<string, unknown>, 'Appearance');
            if (tag) {
                tags.push({
                    ...tag,
                    category: tag.category || 'Appearance',
                    group_slug: tag.group_slug || slug,
                });
            }
        }
        const visible = row.visible_to_gender;
        groups.push({
            slug,
            name,
            selection_mode,
            min_selections: Math.max(0, Number(row.min_selections ?? 0) || 0),
            max_selections: Math.max(0, Number(row.max_selections ?? 1) || 1),
            is_required: Boolean(row.is_required),
            visible_to_gender:
                visible == null || visible === ''
                    ? null
                    : String(visible),
            sort_order: Number(row.sort_order ?? 0) || 0,
            tags,
        });
    }
    return groups;
}
