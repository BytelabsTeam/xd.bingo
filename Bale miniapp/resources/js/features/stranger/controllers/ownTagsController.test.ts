import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const apiGet = vi.hoisted(() => vi.fn());
const showScreen = vi.hoisted(() => vi.fn());
const goBack = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
const setEditForm = vi.hoisted(() => vi.fn());

const storeState = vi.hoisted(() => ({
    editForm: {
        own_tag_ids: [] as number[],
        own_tags_preview: [] as Array<{ id: number; name: string; category: string }>,
        gender: 'male',
    },
    cachedProfile: null as { gender?: string; own_tags?: Array<{ id: number; name: string; category: string }> } | null,
}));

vi.mock('@/platform/api/client', () => ({
    apiGet,
}));

vi.mock('./navigationController', () => ({
    showScreen,
    goBack,
}));

vi.mock('./editProfileController', () => ({
    refreshEditFieldError: vi.fn(),
    saveOwnTagsImmediate: vi.fn(async () => ({ own_tags: [] })),
    formatOwnTagsSaveError: (err: unknown) => (err instanceof Error ? err.message : 'خطا'),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({
            editForm: storeState.editForm,
            cachedProfile: storeState.cachedProfile,
            showToast,
            setEditForm,
            setEditSaving: vi.fn(),
        }),
    },
}));

import {
    __getOwnTagsCategoryCacheSizeForTests,
    __resetOwnTagsWizardForTests,
    ensureAppearanceSelectionValid,
    finishOwnTagsWizard,
    getOwnTagsWizardState,
    goOwnTagsStep,
    openOwnTagsWizard,
    toggleOwnTagSelection,
} from '@/features/stranger/controllers/ownTagsController';

/** Mirrors editProfileController PUT rule for own_tag_ids (keep free of strangerStore). */
function shouldIncludeOwnTagIds(editForm: {
    ownTagsDirty: boolean;
    own_tag_ids: number[];
}): boolean {
    return editForm.ownTagsDirty && editForm.own_tag_ids.length > 0;
}

function catalogPayload(
    category: string,
    tags: Array<{ id: number; name: string; group_slug?: string }>,
    extras: Record<string, unknown> = {},
) {
    return {
        data: tags.map((t) => ({
            id: t.id,
            name: t.name,
            category,
            tag_id: t.id,
            is_active: true,
            sort_order: 0,
            group_slug: t.group_slug,
        })),
        max_per_user: 20,
        categories: ['Appearance', 'Personality', 'Habits'],
        ...extras,
    };
}

const appearanceGroups = [
    {
        slug: 'eyes',
        name: 'رنگ چشم',
        selection_mode: 'single',
        min_selections: 1,
        max_selections: 1,
        is_required: true,
        visible_to_gender: null,
        sort_order: 0,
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
        visible_to_gender: null,
        sort_order: 1,
        tags: [
            { id: 20, name: 'A', category: 'Appearance', tag_id: 20 },
            { id: 21, name: 'B', category: 'Appearance', tag_id: 21 },
            { id: 22, name: 'C', category: 'Appearance', tag_id: 22 },
            { id: 23, name: 'D', category: 'Appearance', tag_id: 23 },
        ],
    },
    {
        slug: 'beard',
        name: 'ریش',
        selection_mode: 'single',
        min_selections: 1,
        max_selections: 1,
        is_required: true,
        visible_to_gender: 'Male',
        sort_order: 2,
        tags: [{ id: 30, name: 'ته‌ریش', category: 'Appearance', tag_id: 30 }],
    },
    {
        slug: 'makeup',
        name: 'آرایش',
        selection_mode: 'single',
        min_selections: 1,
        max_selections: 1,
        is_required: true,
        visible_to_gender: 'Female',
        sort_order: 3,
        tags: [{ id: 40, name: 'آرایش ملایم', category: 'Appearance', tag_id: 40 }],
    },
];

function mockGroupedCatalog() {
    apiGet.mockImplementation(async (path: string) => {
        if (path === '/own-tags' || path === '/own-tags?category=Appearance') {
            return catalogPayload(
                'Appearance',
                [
                    { id: 10, name: 'مشکی', group_slug: 'eyes' },
                    { id: 11, name: 'رنگی', group_slug: 'eyes' },
                    { id: 20, name: 'A', group_slug: 'style' },
                    { id: 30, name: 'ته‌ریش', group_slug: 'beard' },
                    { id: 40, name: 'آرایش ملایم', group_slug: 'makeup' },
                ],
                { groups: appearanceGroups },
            );
        }
        if (path === '/own-tags?category=Personality') {
            return catalogPayload('Personality', [{ id: 100, name: 'شخصیت ۱' }]);
        }
        if (path === '/own-tags?category=Habits') {
            return catalogPayload('Habits', [{ id: 200, name: 'عادت ۱' }]);
        }
        throw new Error(`unexpected path ${path}`);
    });
}

describe('own tags PUT rules', () => {
    it('omits own_tag_ids when not dirty', () => {
        expect(shouldIncludeOwnTagIds({
            ownTagsDirty: false,
            own_tag_ids: [1, 2, 3],
        })).toBe(false);
    });

    it('omits own_tag_ids when dirty but zero selections', () => {
        expect(shouldIncludeOwnTagIds({
            ownTagsDirty: true,
            own_tag_ids: [],
        })).toBe(false);
    });

    it('includes own_tag_ids when dirty with selections', () => {
        expect(shouldIncludeOwnTagIds({
            ownTagsDirty: true,
            own_tag_ids: [4, 5],
        })).toBe(true);
    });

    it('allows own_tag_ids without a client selection cap', () => {
        expect(shouldIncludeOwnTagIds({
            ownTagsDirty: true,
            own_tag_ids: Array.from({ length: 50 }, (_, i) => i + 1),
        })).toBe(true);
    });
});

describe('own tags category prefetch cache', () => {
    beforeEach(() => {
        __resetOwnTagsWizardForTests();
        apiGet.mockReset();
        showScreen.mockReset();
        goBack.mockReset();
        showToast.mockReset();
        storeState.editForm = {
            own_tag_ids: [],
            own_tags_preview: [],
            gender: 'male',
        };
        storeState.cachedProfile = null;
    });

    afterEach(() => {
        __resetOwnTagsWizardForTests();
    });

    it('prefetches the next category after loading the current step', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Appearance') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Personality') {
                return catalogPayload('Personality', [{ id: 2, name: 'شخصیت ۱' }]);
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openOwnTagsWizard();

        // Allow fire-and-forget prefetch to settle.
        await vi.waitFor(() => {
            expect(apiGet).toHaveBeenCalledWith('/own-tags?category=Personality');
        });

        expect(getOwnTagsWizardState().stepIndex).toBe(0);
        expect(getOwnTagsWizardState().stepTags.map((t) => t.id)).toEqual([1]);
        expect(getOwnTagsWizardState().loading).toBe(false);
        expect(__getOwnTagsCategoryCacheSizeForTests()).toBeGreaterThanOrEqual(2);
    });

    it('uses cache on next step without refetching that category', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Appearance') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Personality') {
                return catalogPayload('Personality', [{ id: 2, name: 'شخصیت ۱' }]);
            }
            if (path === '/own-tags?category=Habits') {
                return catalogPayload('Habits', [{ id: 3, name: 'عادت ۱' }]);
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openOwnTagsWizard();
        await vi.waitFor(() => {
            expect(apiGet).toHaveBeenCalledWith('/own-tags?category=Personality');
        });

        const callsBeforeNext = apiGet.mock.calls.length;
        await goOwnTagsStep(1);

        expect(getOwnTagsWizardState().stepIndex).toBe(1);
        expect(getOwnTagsWizardState().stepTags.map((t) => t.id)).toEqual([2]);
        expect(getOwnTagsWizardState().loading).toBe(false);

        const personalityFetches = apiGet.mock.calls.filter(
            ([path]) => path === '/own-tags?category=Personality',
        );
        expect(personalityFetches).toHaveLength(1);
        // Prefetch for Habits may start after landing on Personality.
        expect(apiGet.mock.calls.length).toBeGreaterThanOrEqual(callsBeforeNext);
    });

    it('reuses cache when navigating back', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Appearance') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Personality') {
                return catalogPayload('Personality', [{ id: 2, name: 'شخصیت ۱' }]);
            }
            if (path === '/own-tags?category=Habits') {
                return catalogPayload('Habits', [{ id: 3, name: 'عادت ۱' }]);
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openOwnTagsWizard();
        await vi.waitFor(() => {
            expect(apiGet).toHaveBeenCalledWith('/own-tags?category=Personality');
        });
        await goOwnTagsStep(1);

        const appearanceFetchesBeforeBack = apiGet.mock.calls.filter(
            ([path]) => path === '/own-tags?category=Appearance',
        ).length;

        await goOwnTagsStep(-1);

        expect(getOwnTagsWizardState().stepIndex).toBe(0);
        expect(getOwnTagsWizardState().stepTags.map((t) => t.id)).toEqual([1]);
        expect(getOwnTagsWizardState().loading).toBe(false);
        expect(
            apiGet.mock.calls.filter(([path]) => path === '/own-tags?category=Appearance').length,
        ).toBe(appearanceFetchesBeforeBack);
    });

    it('does not toast when background prefetch fails', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Appearance') {
                return catalogPayload('Appearance', [{ id: 1, name: 'ظاهر ۱' }]);
            }
            if (path === '/own-tags?category=Personality') {
                throw new Error('network down');
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openOwnTagsWizard();
        await vi.waitFor(() => {
            expect(apiGet).toHaveBeenCalledWith('/own-tags?category=Personality');
        });
        // Prefetch catch is async — give it a tick.
        await Promise.resolve();

        expect(showToast).not.toHaveBeenCalled();
        expect(getOwnTagsWizardState().stepTags.map((t) => t.id)).toEqual([1]);
    });
});

describe('own tags appearance groups (5.27.0)', () => {
    beforeEach(() => {
        __resetOwnTagsWizardForTests();
        apiGet.mockReset();
        showScreen.mockReset();
        goBack.mockReset();
        showToast.mockReset();
        setEditForm.mockReset();
        storeState.editForm = {
            own_tag_ids: [],
            own_tags_preview: [],
            gender: 'male',
        };
        storeState.cachedProfile = null;
        mockGroupedCatalog();
    });

    afterEach(() => {
        __resetOwnTagsWizardForTests();
    });

    it('maps groups and filters makeup for male', async () => {
        await openOwnTagsWizard();

        const state = getOwnTagsWizardState();
        expect(state.stepGroups.map((g) => g.slug)).toEqual(['eyes', 'style', 'beard']);
        expect(state.stepGroups.some((g) => g.slug === 'makeup')).toBe(false);
        expect(state.appearanceGroups).toHaveLength(4);
    });

    it('filters beard for female', async () => {
        storeState.editForm.gender = 'female';
        await openOwnTagsWizard();

        expect(getOwnTagsWizardState().stepGroups.map((g) => g.slug)).toEqual(['eyes', 'style', 'makeup']);
    });

    it('replaces single-select within a group', async () => {
        await openOwnTagsWizard();

        toggleOwnTagSelection({ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 });
        toggleOwnTagSelection({ id: 11, name: 'رنگی', category: 'Appearance', tag_id: 11 });

        expect(getOwnTagsWizardState().selectedIds).toEqual([11]);
    });

    it('respects multi max_selections for style', async () => {
        await openOwnTagsWizard();

        toggleOwnTagSelection({ id: 20, name: 'A', category: 'Appearance', tag_id: 20 });
        toggleOwnTagSelection({ id: 21, name: 'B', category: 'Appearance', tag_id: 21 });
        toggleOwnTagSelection({ id: 22, name: 'C', category: 'Appearance', tag_id: 22 });
        toggleOwnTagSelection({ id: 23, name: 'D', category: 'Appearance', tag_id: 23 });

        expect(getOwnTagsWizardState().selectedIds).toEqual([20, 21, 22]);
        expect(showToast).toHaveBeenCalled();
    });

    it('blocks Next when required appearance groups are incomplete', async () => {
        await openOwnTagsWizard();

        toggleOwnTagSelection({ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 });
        // style + beard still missing
        await goOwnTagsStep(1);

        expect(getOwnTagsWizardState().stepIndex).toBe(0);
        expect(showToast).toHaveBeenCalled();
        expect(ensureAppearanceSelectionValid()).toBe(false);
    });

    it('allows Next when required groups are satisfied', async () => {
        await openOwnTagsWizard();

        toggleOwnTagSelection({ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 });
        toggleOwnTagSelection({ id: 20, name: 'A', category: 'Appearance', tag_id: 20 });
        toggleOwnTagSelection({ id: 30, name: 'ته‌ریش', category: 'Appearance', tag_id: 30 });

        await goOwnTagsStep(1);

        expect(getOwnTagsWizardState().stepIndex).toBe(1);
        expect(getOwnTagsWizardState().stepTags.map((t) => t.id)).toEqual([100]);
    });

    it('enforces max 5 tags per category, not a global ungrouped cap', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags' || path === '/own-tags?category=Appearance') {
                return catalogPayload(
                    'Appearance',
                    [{ id: 10, name: 'مشکی', group_slug: 'eyes' }],
                    {
                        max_per_user: 2,
                        groups: [
                            {
                                slug: 'eyes',
                                name: 'رنگ چشم',
                                selection_mode: 'single',
                                min_selections: 1,
                                max_selections: 1,
                                is_required: true,
                                visible_to_gender: null,
                                sort_order: 0,
                                tags: [
                                    { id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 },
                                ],
                            },
                        ],
                    },
                );
            }
            if (path === '/own-tags?category=Personality') {
                return {
                    ...catalogPayload('Personality', [
                        { id: 100, name: 'P1' },
                        { id: 101, name: 'P2' },
                        { id: 102, name: 'P3' },
                        { id: 103, name: 'P4' },
                        { id: 104, name: 'P5' },
                        { id: 105, name: 'P6' },
                    ]),
                    max_per_user: 2,
                };
            }
            if (path === '/own-tags?category=Habits') {
                return {
                    ...catalogPayload('Habits', [
                        { id: 200, name: 'H1' },
                        { id: 201, name: 'H2' },
                        { id: 202, name: 'H3' },
                        { id: 203, name: 'H4' },
                        { id: 204, name: 'H5' },
                        { id: 205, name: 'H6' },
                    ]),
                    max_per_user: 2,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openOwnTagsWizard();
        toggleOwnTagSelection({ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 });
        await goOwnTagsStep(1);

        for (const id of [100, 101, 102, 103, 104, 105]) {
            toggleOwnTagSelection({ id, name: `P${id - 99}`, category: 'Personality', tag_id: id });
        }

        expect(getOwnTagsWizardState().selectedIds).toEqual([10, 100, 101, 102, 103, 104]);
        expect(showToast).toHaveBeenCalled();

        showToast.mockClear();
        await goOwnTagsStep(1);

        for (const id of [200, 201, 202, 203, 204, 205]) {
            toggleOwnTagSelection({ id, name: `H${id - 199}`, category: 'Habits', tag_id: id });
        }

        expect(getOwnTagsWizardState().selectedIds).toEqual([
            10, 100, 101, 102, 103, 104, 200, 201, 202, 203, 204,
        ]);
        expect(showToast).toHaveBeenCalled();
    });

    it('blocks finish when appearance selection is invalid', async () => {
        await openOwnTagsWizard();
        toggleOwnTagSelection({ id: 10, name: 'مشکی', category: 'Appearance', tag_id: 10 });

        finishOwnTagsWizard();

        expect(goBack).not.toHaveBeenCalled();
        expect(setEditForm).not.toHaveBeenCalled();
        expect(showToast).toHaveBeenCalled();
    });
});
