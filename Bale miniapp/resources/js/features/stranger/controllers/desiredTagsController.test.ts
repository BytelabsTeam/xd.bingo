import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const apiGet = vi.hoisted(() => vi.fn());
const apiPut = vi.hoisted(() => vi.fn());
const showScreen = vi.hoisted(() => vi.fn());
const goBack = vi.hoisted(() => vi.fn());
const setOverlayLeaveGuard = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
const storeState = vi.hoisted(() => ({
    currentScreen: 'desired-tags' as string,
    showToast,
    cachedProfile: null as {
        desired_tags?: Array<{ id: number; name: string; category: string; source?: string }>;
    } | null,
    setCachedProfile: vi.fn(),
}));

vi.mock('@/platform/api/client', () => ({
    apiGet,
    apiPut,
}));

vi.mock('./navigationController', () => ({
    showScreen,
    goBack,
    setOverlayLeaveGuard,
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

import {
    __resetDesiredTagsPageForTests,
    confirmClearDesiredTags,
    discardDesiredTagsAndLeave,
    getDesiredTagsPageState,
    isAiDesiredSource,
    isDesiredTagsDirty,
    openDesiredTagsPage,
    requestClearDesiredTags,
    saveDesiredTags,
    toggleDesiredTagSelection,
    visibleDesiredAppearanceGroups,
} from '@/features/stranger/controllers/desiredTagsController';

const desiredGroups = [
    {
        slug: 'hair',
        name: 'مو',
        selection_mode: 'multi',
        min_selections: 0,
        max_selections: 2,
        is_required: false,
        visible_to_gender: null,
        sort_order: 0,
        tags: [
            { id: 40, name: 'موی بلند', category: 'Appearance', tag_id: 40 },
            { id: 41, name: 'موی کوتاه', category: 'Appearance', tag_id: 41 },
        ],
    },
    {
        slug: 'beard',
        name: 'ریش',
        selection_mode: 'multi',
        min_selections: 0,
        max_selections: 1,
        is_required: false,
        visible_to_gender: 'Male',
        sort_order: 1,
        tags: [{ id: 30, name: 'ته‌ریش', category: 'Appearance', tag_id: 30 }],
    },
    {
        slug: 'makeup',
        name: 'آرایش',
        selection_mode: 'multi',
        min_selections: 0,
        max_selections: 1,
        is_required: false,
        visible_to_gender: 'Female',
        sort_order: 2,
        tags: [{ id: 50, name: 'آرایش ملایم', category: 'Appearance', tag_id: 50 }],
    },
];

function catalogPayload(extras: Record<string, unknown> = {}) {
    return {
        data: [
            { id: 40, name: 'موی بلند', category: 'Appearance', tag_id: 40, group_slug: 'hair' },
            { id: 41, name: 'موی کوتاه', category: 'Appearance', tag_id: 41, group_slug: 'hair' },
            { id: 30, name: 'ته‌ریش', category: 'Appearance', tag_id: 30, group_slug: 'beard' },
            { id: 50, name: 'آرایش ملایم', category: 'Appearance', tag_id: 50, group_slug: 'makeup' },
        ],
        groups: desiredGroups,
        max_per_user: null,
        categories: ['Appearance', 'Personality'],
        assignment: 'Desired',
        partner_gender: 'Male',
        ...extras,
    };
}

describe('desired tags page', () => {
    beforeEach(() => {
        __resetDesiredTagsPageForTests();
        apiGet.mockReset();
        apiPut.mockReset();
        showScreen.mockReset();
        goBack.mockReset();
        setOverlayLeaveGuard.mockReset();
        showToast.mockReset();
        storeState.currentScreen = 'desired-tags';
        storeState.cachedProfile = null;
        storeState.setCachedProfile.mockReset();
        storeState.setCachedProfile.mockImplementation((profile) => {
            storeState.cachedProfile = profile;
        });
    });

    afterEach(() => {
        __resetDesiredTagsPageForTests();
    });

    it('loads catalog with assignment=desired and filters Appearance by partner gender', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload();
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [
                        {
                            id: 40,
                            name: 'موی بلند',
                            category: 'Appearance',
                            source: 'AiOnboarding',
                        },
                    ],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            if (path === '/own-tags?assignment=desired&category=Personality') {
                return {
                    data: [
                        { id: 100, name: 'آرام', category: 'Personality', tag_id: 100 },
                        { id: 101, name: 'شوخ', category: 'Personality', tag_id: 101 },
                    ],
                    max_per_user: null,
                    categories: ['Appearance', 'Personality'],
                    assignment: 'Desired',
                    partner_gender: 'Male',
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();

        expect(showScreen).toHaveBeenCalledWith('desired-tags');
        expect(setOverlayLeaveGuard).toHaveBeenCalled();
        expect(getDesiredTagsPageState().selectedIds).toEqual([40]);
        expect(getDesiredTagsPageState().partnerGender).toBe('Male');
        expect(visibleDesiredAppearanceGroups().map((g) => g.slug)).toEqual(['hair', 'beard']);
        expect(getDesiredTagsPageState().tagsByCategory.Personality?.map((t) => t.id)).toEqual([100, 101]);
        expect(isDesiredTagsDirty()).toBe(false);
        expect(isAiDesiredSource(getDesiredTagsPageState().sourceById[40])).toBe(true);
    });

    it('shows all Appearance groups when partner_gender is null', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ partner_gender: null, categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return { desired_tags: [], partner_gender: null, max_per_user: null };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();

        expect(visibleDesiredAppearanceGroups().map((g) => g.slug)).toEqual([
            'hair',
            'beard',
            'makeup',
        ]);
    });

    it('toggles optional Appearance multi-select and marks dirty', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [{ id: 40, name: 'موی بلند', category: 'Appearance', source: 'AiOnboarding' }],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();
        toggleDesiredTagSelection({ id: 41, name: 'موی کوتاه', category: 'Appearance' });
        expect(getDesiredTagsPageState().selectedIds).toEqual([40, 41]);
        expect(isDesiredTagsDirty()).toBe(true);

        toggleDesiredTagSelection({ id: 40, name: 'موی بلند', category: 'Appearance' });
        expect(getDesiredTagsPageState().selectedIds).toEqual([41]);
    });

    it('PUTs the full desired_own_tag_ids list, including empty clear', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [{ id: 40, name: 'موی بلند', category: 'Appearance', source: 'UserOwn' }],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });
        apiPut.mockResolvedValue({
            desired_tags: [
                { id: 40, name: 'موی بلند', category: 'Appearance', source: 'UserOwn' },
                { id: 41, name: 'موی کوتاه', category: 'Appearance', source: 'UserOwn' },
            ],
            partner_gender: 'Male',
            max_per_user: null,
        });

        await openDesiredTagsPage();
        toggleDesiredTagSelection({ id: 41, name: 'موی کوتاه', category: 'Appearance' });
        await saveDesiredTags();

        expect(apiPut).toHaveBeenCalledWith('/profile/desired-tags', {
            desired_own_tag_ids: [40, 41],
        });
        expect(isDesiredTagsDirty()).toBe(false);
        expect(showToast).toHaveBeenCalledWith('ترجیحات ذخیره شد', 'success');
    });

    it('clears all locally after confirm and saves an empty replace', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [{ id: 40, name: 'موی بلند', category: 'Appearance', source: 'UserOwn' }],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });
        apiPut.mockResolvedValue({
            desired_tags: [],
            partner_gender: 'Male',
            max_per_user: null,
        });

        await openDesiredTagsPage();
        requestClearDesiredTags();
        expect(getDesiredTagsPageState().confirm).toBe('clear');
        confirmClearDesiredTags();
        expect(getDesiredTagsPageState().selectedIds).toEqual([]);
        expect(isDesiredTagsDirty()).toBe(true);

        await saveDesiredTags();
        expect(apiPut).toHaveBeenCalledWith('/profile/desired-tags', {
            desired_own_tag_ids: [],
        });
    });

    it('discard restores saved ids then leaves', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [{ id: 40, name: 'موی بلند', category: 'Appearance', source: 'UserOwn' }],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();
        toggleDesiredTagSelection({ id: 41, name: 'موی کوتاه', category: 'Appearance' });
        expect(isDesiredTagsDirty()).toBe(true);

        discardDesiredTagsAndLeave();
        expect(getDesiredTagsPageState().selectedIds).toEqual([40]);
        expect(isDesiredTagsDirty()).toBe(false);
        expect(goBack).toHaveBeenCalled();
    });

    it('lets you pick multiple options in one Appearance group and more than 5 soft tags', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return {
                    data: [],
                    groups: [
                        {
                            slug: 'height',
                            name: 'قد',
                            selection_mode: 'single',
                            min_selections: 1,
                            max_selections: 1,
                            is_required: true,
                            visible_to_gender: null,
                            sort_order: 0,
                            tags: [
                                { id: 1, name: 'متوسط', category: 'Appearance', tag_id: 1 },
                                { id: 2, name: 'بلند', category: 'Appearance', tag_id: 2 },
                            ],
                        },
                    ],
                    max_per_user: null,
                    categories: ['Appearance', 'Personality'],
                    assignment: 'Desired',
                    partner_gender: 'Male',
                };
            }
            if (path === '/profile/desired-tags') {
                return { desired_tags: [], partner_gender: 'Male', max_per_user: null };
            }
            if (path === '/own-tags?assignment=desired&category=Personality') {
                return {
                    data: Array.from({ length: 6 }, (_, i) => ({
                        id: 200 + i,
                        name: `تگ ${i}`,
                        category: 'Personality',
                        tag_id: 200 + i,
                    })),
                    max_per_user: null,
                    categories: ['Appearance', 'Personality'],
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();
        toggleDesiredTagSelection({ id: 1, name: 'متوسط', category: 'Appearance' });
        toggleDesiredTagSelection({ id: 2, name: 'بلند', category: 'Appearance' });
        expect(getDesiredTagsPageState().selectedIds).toEqual([1, 2]);

        for (let i = 0; i < 6; i += 1) {
            toggleDesiredTagSelection({
                id: 200 + i,
                name: `تگ ${i}`,
                category: 'Personality',
            });
        }
        expect(getDesiredTagsPageState().selectedIds).toHaveLength(8);
        expect(showToast).not.toHaveBeenCalled();
    });

    it('seeds selected chips from desired_own_tag_ids when the chip list is empty', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                return {
                    desired_tags: [],
                    desired_own_tag_ids: [40, 41],
                    partner_gender: 'Male',
                    max_per_user: null,
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();

        expect(getDesiredTagsPageState().selectedIds).toEqual([40, 41]);
        expect(isDesiredTagsDirty()).toBe(false);
    });

    it('falls back to GET /profile desired_tags when dedicated GET fails', async () => {
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/own-tags?assignment=desired') {
                return catalogPayload({ categories: ['Appearance'] });
            }
            if (path === '/profile/desired-tags') {
                throw new Error('No query results for model [App\\Models\\User] desired-tags');
            }
            if (path === '/profile') {
                return {
                    id: 7,
                    display_name: 'سارا',
                    desired_tags: [
                        {
                            id: 40,
                            name: 'موی بلند',
                            category: 'Appearance',
                            source: 'AiOnboarding',
                        },
                    ],
                };
            }
            throw new Error(`unexpected path ${path}`);
        });

        await openDesiredTagsPage();

        expect(getDesiredTagsPageState().selectedIds).toEqual([40]);
        expect(isAiDesiredSource(getDesiredTagsPageState().sourceById[40])).toBe(true);
        expect(showToast).not.toHaveBeenCalled();
    });
});
