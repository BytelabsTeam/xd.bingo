<?php

namespace App\Support;

/**
 * Canonical Appearance own-tag group definitions and catalog mapping helpers.
 */
final class OwnTagAppearanceGroups
{
    /**
     * @return list<array{
     *     slug: string,
     *     name: string,
     *     selection_mode: string,
     *     min_selections: int,
     *     max_selections: int,
     *     is_required: bool,
     *     visible_to_gender: string|null,
     *     sort_order: int
     * }>
     */
    public static function definitions(): array
    {
        return [
            [
                'slug' => 'height',
                'name' => 'قد',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 10,
            ],
            [
                'slug' => 'body_type',
                'name' => 'هیکل',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 20,
            ],
            [
                'slug' => 'skin_tone',
                'name' => 'رنگ پوست',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 30,
            ],
            [
                'slug' => 'eye_color',
                'name' => 'رنگ چشم',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 40,
            ],
            [
                'slug' => 'hair',
                'name' => 'مو',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 50,
            ],
            [
                'slug' => 'beard',
                'name' => 'ریش',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => 'Male',
                'sort_order' => 60,
            ],
            [
                'slug' => 'makeup',
                'name' => 'آرایش',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => 'Female',
                'sort_order' => 70,
            ],
            [
                'slug' => 'style',
                'name' => 'استایل',
                'selection_mode' => 'multi',
                'min_selections' => 1,
                'max_selections' => 3,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 80,
            ],
            [
                'slug' => 'tattoo',
                'name' => 'تاتو',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 90,
            ],
            [
                'slug' => 'piercing',
                'name' => 'پیرسینگ',
                'selection_mode' => 'single',
                'min_selections' => 1,
                'max_selections' => 1,
                'is_required' => true,
                'visible_to_gender' => null,
                'sort_order' => 100,
            ],
        ];
    }

    /**
     * Map existing Appearance tag names (exact) → group slug.
     * Names not listed here stay ungrouped until deactivated or manually assigned.
     *
     * @return array<string, string> name => slug
     */
    public static function nameToGroupSlug(): array
    {
        return [
            'قد بلند' => 'height',
            'قد متوسط' => 'height',
            'قد کوتاه' => 'height',

            'ریزنقش' => 'body_type',
            'هیکل متناسب' => 'body_type',
            'هیکل متوسط' => 'body_type',
            'درشت‌اندام' => 'body_type',
            'اندام ورزشی' => 'body_type',
            'عضلانی' => 'body_type',
            'لاغر و خوش‌فرم' => 'body_type',

            'پوست روشن' => 'skin_tone',
            'پوست گندمی' => 'skin_tone',
            'پوست برنزه' => 'skin_tone',
            'پوست تیره' => 'skin_tone',

            'چشم مشکی' => 'eye_color',
            'چشم عسلی' => 'eye_color',
            'چشم سبز' => 'eye_color',
            'چشم رنگی' => 'eye_color',

            'موی کوتاه' => 'hair',
            'موی بلند' => 'hair',
            'موی فر' => 'hair',
            'موی صاف' => 'hair',
            'موی مواج' => 'hair',
            'کچل' => 'hair',

            'صورت بدون ریش' => 'beard',
            'بدون ریش' => 'beard',
            'ته‌ریش شیک' => 'beard',
            'ته‌ریش' => 'beard',
            'ریش کوتاه' => 'beard',
            'ریش پرپشت' => 'beard',
            'ریش بلند' => 'beard',

            'بدون آرایش' => 'makeup',
            'آرایش ملایم' => 'makeup',
            'آرایش زیاد' => 'makeup',

            'تیپ اسپرت' => 'style',
            'تیپ رسمی' => 'style',
            'استایل خیابانی' => 'style',
            'استایل مینیمال' => 'style',
            'استایل کژوال' => 'style',
            'استایل روزمره' => 'style',
            'ساده و شیک' => 'style',
            'کلاسیک' => 'style',

            'طرفدار تتو' => 'tattoo',
            'تاتو دارم' => 'tattoo',
            'تاتو ندارم' => 'tattoo',

            'پیرسینگ‌دار' => 'piercing',
            'پیرسینگ دارم' => 'piercing',
            'پیرسینگ ندارم' => 'piercing',
        ];
    }

    /**
     * Soft / relative Appearance tags to deactivate (keep rows + assignments).
     *
     * @return list<string>
     */
    public static function softNamesToDeactivate(): array
    {
        return [
            'موی مشکی',
            'موی رنگ‌شده',
            'رنگ‌مو تغییر می‌ده',
            'سبیل مرتب',
            'ابروی پرپشت',
            'لبخند دائمی',
            'چال گونه',
            'عینکی همیشگی',
            'لنزی',
            'عاشق مد روز',
            'برند‌دوست',
            'اسکین‌کر حرفه‌ای',
            'مراقب پوست',
            'عطر همیشگی',
            'ساعت‌کالکشنر',
            'کفش‌کالکشنر',
            'ناخن‌کار حرفه‌ای',
            'کلاه‌دوست',
            'عینک آفتابی‌دوست',
            'هیکل قدرتی',
            'تناسب‌اندام‌دار',
            'خوش‌پوش',
            'ساده‌پوش',
            'شیک و مرتب',
            'چهره مهربون',
            'نگاه گرم',
        ];
    }

    /**
     * In-place renames for clearer facet labels (name only; group mapping uses new name after).
     *
     * @return array<string, string> oldName => newName
     */
    public static function renames(): array
    {
        return [
            'طرفدار تتو' => 'تاتو دارم',
            'پیرسینگ‌دار' => 'پیرسینگ دارم',
            'ته‌ریش شیک' => 'ته‌ریش',
            'صورت بدون ریش' => 'بدون ریش',
            'ریش پرپشت' => 'ریش بلند',
        ];
    }

    /**
     * Ensure these active tags exist (name => group slug).
     *
     * @return array<string, string>
     */
    public static function ensureActiveTags(): array
    {
        return [
            'قد بلند' => 'height',
            'قد متوسط' => 'height',
            'قد کوتاه' => 'height',

            'ریزنقش' => 'body_type',
            'هیکل متناسب' => 'body_type',
            'درشت‌اندام' => 'body_type',
            'اندام ورزشی' => 'body_type',
            'عضلانی' => 'body_type',
            'لاغر و خوش‌فرم' => 'body_type',

            'پوست روشن' => 'skin_tone',
            'پوست گندمی' => 'skin_tone',
            'پوست برنزه' => 'skin_tone',
            'پوست تیره' => 'skin_tone',

            'چشم مشکی' => 'eye_color',
            'چشم عسلی' => 'eye_color',
            'چشم سبز' => 'eye_color',
            'چشم رنگی' => 'eye_color',

            'موی کوتاه' => 'hair',
            'موی بلند' => 'hair',
            'موی فر' => 'hair',
            'موی صاف' => 'hair',
            'موی مواج' => 'hair',
            'کچل' => 'hair',

            'بدون ریش' => 'beard',
            'ته‌ریش' => 'beard',
            'ریش کوتاه' => 'beard',
            'ریش بلند' => 'beard',

            'بدون آرایش' => 'makeup',
            'آرایش ملایم' => 'makeup',
            'آرایش زیاد' => 'makeup',

            'تیپ اسپرت' => 'style',
            'تیپ رسمی' => 'style',
            'استایل خیابانی' => 'style',
            'استایل مینیمال' => 'style',
            'استایل کژوال' => 'style',
            'استایل روزمره' => 'style',
            'ساده و شیک' => 'style',
            'کلاسیک' => 'style',

            'تاتو دارم' => 'tattoo',
            'تاتو ندارم' => 'tattoo',

            'پیرسینگ دارم' => 'piercing',
            'پیرسینگ ندارم' => 'piercing',
        ];
    }
}
