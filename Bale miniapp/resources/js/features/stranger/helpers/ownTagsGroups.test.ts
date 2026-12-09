import { describe, expect, it } from 'vitest';
import type { OwnTagGroup } from '@/platform/api/types';
import {
    appearanceGroupTagIds,
    countSelectedInCategory,
    countUngroupedSelected,
    filterGroupsForGender,
    filterGroupsForPartnerGender,
    findGroupForTag,
    mapOwnTagGroups,
    validateAppearanceSelection,
} from '@/features/stranger/helpers/ownTagsGroups';

function group(partial: Partial<OwnTagGroup> & Pick<OwnTagGroup, 'slug' | 'name' | 'tags'>): OwnTagGroup {
    return {
        selection_mode: 'single',
        min_selections: 1,
        max_selections: 1,
        is_required: true,
        visible_to_gender: null,
        sort_order: 0,
        ...partial,
    };
}

describe('ownTagsGroups helpers', () => {
    it('maps groups from catalog payload', () => {
        const groups = mapOwnTagGroups([
            {
                slug: 'eyes',
                name: 'رنگ چشم',
                selection_mode: 'single',
                min_selections: 1,
                max_selections: 1,
                is_required: true,
                visible_to_gender: null,
                sort_order: 2,
                tags: [
                    { id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 },
                    { id: 11, name: 'رنگی', category: 'Appearance', tag_id: 11 },
                ],
            },
            {
                slug: 'style',
                name: 'استایل',
                selection_mode: 'multi',
                min_selections: 1,
                max_selections: 3,
                is_required: true,
                sort_order: 1,
                tags: [{ id: 20, name: 'کژوال', category: 'Appearance', tag_id: 20 }],
            },
        ]);

        expect(groups).toHaveLength(2);
        expect(groups[0].slug).toBe('eyes');
        expect(groups[0].tags).toHaveLength(2);
        expect(groups[0].tags[0].group_slug).toBe('eyes');
        expect(groups[1].selection_mode).toBe('multi');
        expect(groups[1].max_selections).toBe(3);
    });

    it('filters beard/makeup by gender', () => {
        const groups = [
            group({
                slug: 'beard',
                name: 'ریش',
                visible_to_gender: 'Male',
                sort_order: 1,
                tags: [{ id: 1, name: 'ته‌ریش', category: 'Appearance', tag_id: 1 }],
            }),
            group({
                slug: 'makeup',
                name: 'آرایش',
                visible_to_gender: 'Female',
                sort_order: 2,
                tags: [{ id: 2, name: 'آرایش ملایم', category: 'Appearance', tag_id: 2 }],
            }),
            group({
                slug: 'eyes',
                name: 'چشم',
                sort_order: 0,
                tags: [{ id: 3, name: 'مشکی', category: 'Appearance', tag_id: 3 }],
            }),
        ];

        const male = filterGroupsForGender(groups, 'male');
        expect(male.map((g) => g.slug)).toEqual(['eyes', 'beard']);

        const female = filterGroupsForGender(groups, 'female');
        expect(female.map((g) => g.slug)).toEqual(['eyes', 'makeup']);
    });

    it('shows every Appearance group when partner gender is null', () => {
        const groups = [
            group({
                slug: 'beard',
                name: 'ریش',
                visible_to_gender: 'Male',
                sort_order: 1,
                tags: [{ id: 1, name: 'ته‌ریش', category: 'Appearance', tag_id: 1 }],
            }),
            group({
                slug: 'makeup',
                name: 'آرایش',
                visible_to_gender: 'Female',
                sort_order: 2,
                tags: [{ id: 2, name: 'آرایش ملایم', category: 'Appearance', tag_id: 2 }],
            }),
            group({
                slug: 'eyes',
                name: 'چشم',
                sort_order: 0,
                tags: [{ id: 3, name: 'مشکی', category: 'Appearance', tag_id: 3 }],
            }),
        ];

        expect(filterGroupsForPartnerGender(groups, null).map((g) => g.slug)).toEqual([
            'eyes',
            'beard',
            'makeup',
        ]);
        expect(filterGroupsForPartnerGender(groups, 'Male').map((g) => g.slug)).toEqual([
            'eyes',
            'beard',
        ]);
    });

    it('validates required single and multi style bounds', () => {
        const groups = [
            group({
                slug: 'eyes',
                name: 'چشم',
                tags: [
                    { id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 },
                    { id: 11, name: 'رنگی', category: 'Appearance', tag_id: 11 },
                ],
            }),
            group({
                slug: 'style',
                name: 'استایل',
                selection_mode: 'multi',
                min_selections: 1,
                max_selections: 3,
                tags: [
                    { id: 20, name: 'A', category: 'Appearance', tag_id: 20 },
                    { id: 21, name: 'B', category: 'Appearance', tag_id: 21 },
                    { id: 22, name: 'C', category: 'Appearance', tag_id: 22 },
                    { id: 23, name: 'D', category: 'Appearance', tag_id: 23 },
                ],
            }),
        ];

        expect(validateAppearanceSelection(groups, []).ok).toBe(false);
        expect(validateAppearanceSelection(groups, [10]).ok).toBe(false);
        expect(validateAppearanceSelection(groups, [10, 20]).ok).toBe(true);
        expect(validateAppearanceSelection(groups, [10, 20, 21, 22]).ok).toBe(true);

        const tooMany = validateAppearanceSelection(groups, [10, 20, 21, 22, 23]);
        expect(tooMany.ok).toBe(false);
        if (!tooMany.ok) {
            expect(tooMany.group.slug).toBe('style');
        }
    });

    it('counts ungrouped selections excluding appearance group tags', () => {
        const groups = [
            group({
                slug: 'eyes',
                name: 'چشم',
                tags: [{ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 }],
            }),
        ];
        const appearanceIds = appearanceGroupTagIds(groups);
        expect(countUngroupedSelected([10, 100, 101], appearanceIds)).toBe(2);
        expect(findGroupForTag(groups, 10)?.slug).toBe('eyes');
        expect(findGroupForTag(groups, 100)).toBeUndefined();
    });

    it('counts selections within a single category', () => {
        const tagById = {
            10: { category: 'Appearance' },
            100: { category: 'Personality' },
            101: { category: 'Personality' },
            200: { category: 'Habits' },
        };
        expect(countSelectedInCategory([10, 100, 101, 200], 'Personality', tagById)).toBe(2);
        expect(countSelectedInCategory([10, 100, 101, 200], 'Habits', tagById)).toBe(1);
        expect(countSelectedInCategory([10, 100, 101, 200], 'Values', tagById)).toBe(0);
    });
});
