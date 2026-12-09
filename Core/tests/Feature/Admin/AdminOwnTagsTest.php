<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductSettingKey;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\ProductSetting;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Admin\AdminTestCase;

class AdminOwnTagsTest extends AdminTestCase
{
    public function test_admin_can_crud_own_tags_and_filter_by_category(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/own-tags', [
            'name' => 'کتاب‌خوان',
            'category' => TagType::Interests->value,
            'is_active' => true,
            'sort_order' => 1,
        ])->assertCreated();

        $id = (int) OwnTag::query()->where('name', 'کتاب‌خوان')->value('id');
        $this->assertNotSame(0, $id);
        $this->assertDatabaseHas('tags', [
            'id' => $id,
            'type' => TagType::Interests->value,
        ]);

        $this->postJson('/api/admin/own-tags', [
            'name' => 'آرام',
            'category' => TagType::Personality->value,
        ])->assertCreated();

        $list = $this->getJson('/api/admin/own-tags?category='.TagType::Interests->value)
            ->assertOk();

        $names = collect($list->json('data'))->pluck('name')->all();
        $this->assertContains('کتاب‌خوان', $names);
        $this->assertNotContains('آرام', $names);

        $this->putJson('/api/admin/own-tags/'.$id, [
            'name' => 'کتاب‌دوست',
            'is_active' => false,
        ])->assertOk();

        $this->assertDatabaseHas('tags', [
            'id' => $id,
            'name' => 'کتاب‌دوست',
            'is_active' => false,
        ]);

        $this->deleteJson('/api/admin/own-tags/'.$id)
            ->assertOk();

        $this->assertFalse(OwnTag::query()->where('id', $id)->exists());
    }

    public function test_own_tags_max_setting_updates_redis_forever_cache(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'onboarding' => [
                'own_tags_max_per_user' => 7,
            ],
        ])->assertOk();

        $settings = app(ProductSettingsService::class);
        $this->assertSame(7, $settings->getInt(ProductSettingKey::OwnTagsMaxPerUser, 10));

        $cached = Cache::get('product_settings:all');
        $this->assertIsArray($cached);
        $this->assertSame(7, (int) ($cached[ProductSettingKey::OwnTagsMaxPerUser->value] ?? 0));

        $this->assertDatabaseHas('product_settings', [
            'key' => ProductSettingKey::OwnTagsMaxPerUser->value,
        ]);

        $row = ProductSetting::query()->find(ProductSettingKey::OwnTagsMaxPerUser->value);
        $this->assertSame(7, $row?->value['v'] ?? null);
    }

    public function test_admin_can_bulk_upsert_and_export_own_tags(): void
    {
        $this->actingAsAdmin();

        $this->postJson('/api/admin/own-tags/bulk', [
            'rows' => [
                [
                    'name' => 'ورزشی',
                    'category' => TagType::Interests->value,
                    'is_active' => true,
                    'sort_order' => 2,
                ],
                [
                    'name' => 'مهربان',
                    'category' => TagType::Personality->value,
                    'sort_order' => 1,
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.upserted', 2)
            ->assertJsonPath('data.skipped', 0);

        $this->assertTrue(OwnTag::query()->where('name', 'ورزشی')->where('type', TagType::Interests)->exists());
        $this->assertTrue(OwnTag::query()->where('name', 'مهربان')->where('type', TagType::Personality)->exists());

        $this->postJson('/api/admin/own-tags/bulk', [
            'rows' => [
                [
                    'name' => 'ورزشی',
                    'category' => TagType::Interests->value,
                    'is_active' => false,
                    'sort_order' => 9,
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.upserted', 1);

        $this->assertDatabaseHas('tags', [
            'name' => 'ورزشی',
            'type' => TagType::Interests->value,
            'is_active' => false,
            'sort_order' => 9,
        ]);

        $export = $this->getJson('/api/admin/own-tags/export')->assertOk();
        $names = collect($export->json('data'))->pluck('name')->all();
        $this->assertContains('ورزشی', $names);
        $this->assertContains('مهربان', $names);

        $filtered = $this->getJson('/api/admin/own-tags/export?category='.TagType::Interests->value)
            ->assertOk();
        $this->assertSame(['ورزشی'], collect($filtered->json('data'))->pluck('name')->all());
    }

    public function test_admin_can_assign_group_slug_and_list_groups(): void
    {
        $this->actingAsAdmin();

        $groups = $this->getJson('/api/admin/own-tags/groups')
            ->assertOk()
            ->json('data');
        $this->assertNotEmpty($groups);
        $slugs = collect($groups)->pluck('slug')->all();
        $this->assertContains('hair', $slugs);

        $this->postJson('/api/admin/own-tags', [
            'name' => 'موی تستی',
            'category' => TagType::Appearance->value,
            'group_slug' => 'hair',
            'is_active' => true,
            'sort_order' => 99,
        ])->assertCreated()
            ->assertJsonPath('data.group_slug', 'hair');

        $this->postJson('/api/admin/own-tags/bulk', [
            'rows' => [
                [
                    'name' => 'قد تستی',
                    'category' => TagType::Appearance->value,
                    'group_slug' => 'height',
                    'is_active' => true,
                    'sort_order' => 5,
                ],
            ],
        ])->assertOk()->assertJsonPath('data.upserted', 1);

        $this->assertDatabaseHas('tags', [
            'name' => 'قد تستی',
            'type' => TagType::Appearance->value,
        ]);
        $tag = OwnTag::query()->where('name', 'قد تستی')->with('group')->first();
        $this->assertSame('height', $tag?->group?->slug);
    }
}
