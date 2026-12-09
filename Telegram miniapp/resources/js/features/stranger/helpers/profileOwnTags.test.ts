import { describe, expect, it } from 'vitest';
import type { OwnTag } from '@/platform/api/types';
import {
    formatAppearanceValues,
    groupProfileChipTags,
    inferAppearanceFacetSlug,
    partitionProfileOwnTags,
} from './profileOwnTags';

function tag(partial: Partial<OwnTag> & Pick<OwnTag, 'id' | 'name'>): OwnTag {
    return {
        category: partial.category ?? 'Appearance',
        tag_id: partial.tag_id ?? partial.id,
        ...partial,
    };
}

describe('inferAppearanceFacetSlug', () => {
    it('classifies common Persian Appearance names', () => {
        expect(inferAppearanceFacetSlug('چشم عسلی')).toBe('eyes');
        expect(inferAppearanceFacetSlug('موی مشکی')).toBe('hair');
        expect(inferAppearanceFacetSlug('کچل')).toBe('hair');
        expect(inferAppearanceFacetSlug('هیکل متناسب')).toBe('body');
        expect(inferAppearanceFacetSlug('عضلانی')).toBe('body');
        expect(inferAppearanceFacetSlug('استایل خیابانی')).toBe('style');
        expect(inferAppearanceFacetSlug('تیپ اسپرت')).toBe('style');
        expect(inferAppearanceFacetSlug('پوست روشن')).toBe('skin');
        expect(inferAppearanceFacetSlug('قد بلند')).toBe('height');
        expect(inferAppearanceFacetSlug('ته‌ریش شیک')).toBe('beard');
        expect(inferAppearanceFacetSlug('آرایش ملایم')).toBe('makeup');
    });

    it('leaves soft / ungrouped names as chips', () => {
        expect(inferAppearanceFacetSlug('چهره مهربون')).toBeNull();
        expect(inferAppearanceFacetSlug('نگاه گرم')).toBeNull();
        expect(inferAppearanceFacetSlug('عطر همیشگی')).toBeNull();
        expect(inferAppearanceFacetSlug('عینکی همیشگی')).toBeNull();
    });
});

describe('partitionProfileOwnTags', () => {
    it('builds appearance attribute rows and keeps other tags as chips', () => {
        const result = partitionProfileOwnTags([
            tag({ id: 1, name: 'هیکل متناسب' }),
            tag({ id: 2, name: 'استایل مینیمال' }),
            tag({ id: 3, name: 'تیپ اسپرت' }),
            tag({ id: 4, name: 'چشم سبز' }),
            tag({ id: 5, name: 'موی فر' }),
            tag({ id: 6, name: 'کوهنوردی', category: 'Lifestyle' }),
            tag({ id: 7, name: 'چهره مهربون' }),
        ]);

        expect(result.appearanceRows.map((r) => r.slug)).toEqual([
            'body',
            'style',
            'eyes',
            'hair',
        ]);
        expect(result.appearanceRows.find((r) => r.slug === 'style')?.values).toEqual([
            'استایل مینیمال',
            'تیپ اسپرت',
        ]);
        expect(result.appearanceRows.find((r) => r.slug === 'body')?.label).toBe('هیکل');
        expect(result.chipTags.map((t) => t.name)).toEqual(['کوهنوردی', 'چهره مهربون']);
    });

    it('prefers group_slug over name heuristics', () => {
        const result = partitionProfileOwnTags([
            tag({ id: 1, name: 'عسلی', group_slug: 'eyes' }),
            tag({ id: 2, name: 'کژوال', group_slug: 'style' }),
            tag({ id: 3, name: 'کوهنوردی', category: 'Lifestyle', group_slug: undefined }),
        ]);

        expect(result.appearanceRows).toEqual([
            { slug: 'style', label: 'استایل', values: ['کژوال'] },
            { slug: 'eyes', label: 'رنگ چشم', values: ['عسلی'] },
        ]);
        expect(result.chipTags.map((t) => t.name)).toEqual(['کوهنوردی']);
    });

    it('formats multi values with Persian comma', () => {
        expect(formatAppearanceValues(['آ', 'ب'])).toBe('آ، ب');
    });
});

describe('groupProfileChipTags', () => {
    it('groups chips into wizard category sections in stable order', () => {
        const sections = groupProfileChipTags([
            tag({ id: 1, name: 'کوهنوردی', category: 'Lifestyle' }),
            tag({ id: 2, name: 'صبور', category: 'Personality' }),
            tag({ id: 3, name: 'ورزشی', category: 'Habits' }),
            tag({ id: 4, name: 'خانواده‌دوست', category: 'Values' }),
            tag({ id: 5, name: 'موسیقی', category: 'Interests' }),
            tag({ id: 6, name: 'زودخیز', category: 'Habits' }),
            tag({ id: 7, name: 'چهره مهربون', category: 'Appearance' }),
        ]);

        expect(sections.map((s) => s.category)).toEqual([
            'Personality',
            'Habits',
            'Lifestyle',
            'Interests',
            'Values',
            'Appearance',
        ]);
        expect(sections[0]).toMatchObject({ label: 'شخصیت', tags: [{ name: 'صبور' }] });
        expect(sections[1].label).toBe('عادت‌ها');
        expect(sections[1].tags.map((t) => t.name)).toEqual(['ورزشی', 'زودخیز']);
        expect(sections.find((s) => s.category === 'Appearance')?.label).toBe('ظاهر');
    });

    it('puts unknown categories into سایر', () => {
        const sections = groupProfileChipTags([
            tag({ id: 1, name: 'ناشناس', category: 'WeirdStuff' }),
            tag({ id: 2, name: 'بدون دسته', category: '' }),
            tag({ id: 3, name: 'صمیمی', category: 'Personality' }),
        ]);

        expect(sections.map((s) => s.category)).toEqual(['Personality', 'Other']);
        expect(sections[1].label).toBe('سایر');
        expect(sections[1].tags.map((t) => t.name)).toEqual(['ناشناس', 'بدون دسته']);
    });
});
