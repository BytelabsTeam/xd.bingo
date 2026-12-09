import type { OwnTag } from '@/platform/api/types';

export type ProfileAppearanceRow = {
    slug: string;
    label: string;
    values: string[];
};

export type PartitionedProfileOwnTags = {
    appearanceRows: ProfileAppearanceRow[];
    chipTags: OwnTag[];
};

export type ProfileChipTagSection = {
    category: string;
    label: string;
    tags: OwnTag[];
};

/** Display order for non-Appearance chip sections on profile view. */
const CHIP_CATEGORY_ORDER = [
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
    'Appearance',
] as const;

const CHIP_CATEGORY_LABELS: Record<string, string> = {
    Appearance: 'ظاهر',
    Personality: 'شخصیت',
    Habits: 'عادت‌ها',
    Lifestyle: 'سبک زندگی',
    Interests: 'علاقه‌مندی‌ها',
    Values: 'ارزش‌ها',
};

const OTHER_CHIP_CATEGORY = 'Other';
const OTHER_CHIP_LABEL = 'سایر';

/** Display order + Persian labels for Appearance facets on profile view. */
const APPEARANCE_FACET_ORDER: Array<{ slug: string; label: string }> = [
    { slug: 'body', label: 'هیکل' },
    { slug: 'style', label: 'استایل' },
    { slug: 'eyes', label: 'رنگ چشم' },
    { slug: 'hair', label: 'رنگ مو' },
    { slug: 'skin', label: 'پوست' },
    { slug: 'height', label: 'قد' },
    { slug: 'beard', label: 'ریش' },
    { slug: 'makeup', label: 'آرایش' },
    { slug: 'tattoo', label: 'تتو' },
    { slug: 'piercing', label: 'پیرسینگ' },
];

const SLUG_ALIASES: Record<string, string> = {
    body_type: 'body',
    body: 'body',
    style: 'style',
    eyes: 'eyes',
    eye: 'eyes',
    hair: 'hair',
    skin: 'skin',
    height: 'height',
    beard: 'beard',
    makeup: 'makeup',
    tattoo: 'tattoo',
    piercing: 'piercing',
};

function normalizeSlug(raw: string | undefined): string | null {
    if (!raw) return null;
    const key = raw.trim().toLowerCase();
    return SLUG_ALIASES[key] ?? null;
}

/**
 * Infer facet slug from legacy flat Appearance tag names (pre–5.27 / no group_slug).
 * Returns null when the tag should stay as a free chip.
 */
export function inferAppearanceFacetSlug(name: string): string | null {
    const n = name.trim();
    if (!n) return null;

    if (/^چشم/.test(n)) return 'eyes';
    if (/^موی|^کچل|رنگ[‌\-]?مو/.test(n)) return 'hair';
    if (/^پوست/.test(n)) return 'skin';
    if (/^قد\s/.test(n) || n === 'قد بلند' || n === 'قد متوسط' || n === 'قد کوتاه') return 'height';
    if (
        /هیکل|اندام|عضلانی|ریزنقش|تناسب|لاغر/.test(n)
    ) {
        return 'body';
    }
    if (
        /^تیپ|^استایل|خوش[‌\-]?پوش|ساده[‌\-]?پوش|شیک و مرتب|ساده و شیک|عاشق مد|برند/.test(n)
    ) {
        return 'style';
    }
    if (/ریش|ته[‌\-]?ریش|سبیل|صورت بدون ریش/.test(n)) return 'beard';
    if (/آرایش|بدون آرایش/.test(n)) return 'makeup';
    if (/تتو|تاتو/.test(n)) return 'tattoo';
    if (/پیرسینگ/.test(n)) return 'piercing';

    return null;
}

function resolveFacetSlug(tag: OwnTag): string | null {
    const fromGroup = normalizeSlug(tag.group_slug);
    if (fromGroup) return fromGroup;

    const category = (tag.category || '').trim();
    if (category && category !== 'Appearance') {
        return null;
    }

    // Untyped / Appearance tags: classify by name when possible.
    if (!category || category === 'Appearance') {
        return inferAppearanceFacetSlug(tag.name);
    }

    return null;
}

/**
 * Split profile own_tags into Appearance attribute rows (label → values)
 * and remaining free tags shown as chips.
 */
export function partitionProfileOwnTags(tags: OwnTag[]): PartitionedProfileOwnTags {
    const bySlug = new Map<string, string[]>();
    const chipTags: OwnTag[] = [];

    for (const tag of tags) {
        const name = (tag.name || '').trim();
        if (!name) continue;

        const slug = resolveFacetSlug(tag);
        if (!slug) {
            chipTags.push(tag);
            continue;
        }

        const list = bySlug.get(slug);
        if (list) {
            if (!list.includes(name)) list.push(name);
        } else {
            bySlug.set(slug, [name]);
        }
    }

    const appearanceRows: ProfileAppearanceRow[] = [];
    for (const facet of APPEARANCE_FACET_ORDER) {
        const values = bySlug.get(facet.slug);
        if (values && values.length > 0) {
            appearanceRows.push({
                slug: facet.slug,
                label: facet.label,
                values,
            });
        }
    }

    return { appearanceRows, chipTags };
}

export function formatAppearanceValues(values: string[]): string {
    return values.join('، ');
}

/**
 * Group free chip tags into labeled sections matching the own-tags wizard
 * categories (Personality → Values), preserving selection order within each.
 */
export function groupProfileChipTags(tags: OwnTag[]): ProfileChipTagSection[] {
    const buckets = new Map<string, OwnTag[]>();

    for (const tag of tags) {
        const raw = (tag.category || '').trim();
        const category = raw && CHIP_CATEGORY_LABELS[raw] ? raw : OTHER_CHIP_CATEGORY;
        const list = buckets.get(category);
        if (list) {
            list.push(tag);
        } else {
            buckets.set(category, [tag]);
        }
    }

    const sections: ProfileChipTagSection[] = [];
    for (const category of CHIP_CATEGORY_ORDER) {
        const sectionTags = buckets.get(category);
        if (!sectionTags?.length) continue;
        sections.push({
            category,
            label: CHIP_CATEGORY_LABELS[category] ?? category,
            tags: sectionTags,
        });
    }

    const other = buckets.get(OTHER_CHIP_CATEGORY);
    if (other?.length) {
        sections.push({
            category: OTHER_CHIP_CATEGORY,
            label: OTHER_CHIP_LABEL,
            tags: other,
        });
    }

    return sections;
}
