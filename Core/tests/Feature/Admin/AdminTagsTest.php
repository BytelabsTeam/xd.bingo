<?php

namespace Tests\Feature\Admin;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Support\ApiErrorCode;
use Laravel\Sanctum\Sanctum;

class AdminTagsTest extends AdminTestCase
{
    public function test_non_admin_cannot_list_tags(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/tags')->assertForbidden();
    }

    public function test_admin_can_list_filter_and_see_counts(): void
    {
        $this->actingAsAdmin();

        $selfTag = Tag::query()->create([
            'name' => 'برون‌گرا',
            'name_normalized' => 'برون‌گرا',
            'type' => TagType::Personality,
        ]);
        $desiredOnly = Tag::query()->create([
            'name' => 'اهل گفتگو',
            'name_normalized' => 'اهل گفتگو',
            'type' => TagType::Personality,
        ]);
        Tag::query()->create([
            'name' => 'ورزشی',
            'name_normalized' => 'ورزشی',
            'type' => TagType::Habits,
        ]);

        $user = User::factory()->create();
        $user->tags()->attach($selfTag->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($desiredOnly->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $list = $this->getJson('/api/admin/tags?type='.TagType::Personality->value)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    ['id', 'name', 'type', 'self_count', 'desired_count', 'own_tag', 'is_active', 'created_at'],
                ],
                'meta',
            ]);

        $names = collect($list->json('data'))->pluck('name')->all();
        $this->assertContains('برون‌گرا', $names);
        $this->assertContains('اهل گفتگو', $names);
        $this->assertNotContains('ورزشی', $names);

        $selfRow = collect($list->json('data'))->firstWhere('id', $selfTag->id);
        $this->assertSame(1, $selfRow['self_count']);
        $this->assertSame(0, $selfRow['desired_count']);

        $desiredRow = collect($list->json('data'))->firstWhere('id', $desiredOnly->id);
        $this->assertSame(0, $desiredRow['self_count']);
        $this->assertSame(1, $desiredRow['desired_count']);

        $this->getJson('/api/admin/tags?search=برون')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'برون‌گرا');
    }

    public function test_admin_can_create_and_rename_tag(): void
    {
        $this->actingAsAdmin();

        $created = $this->postJson('/api/admin/tags', [
            'name' => 'هدف‌گرا',
            'type' => TagType::Values->value,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'هدف‌گرا')
            ->assertJsonPath('data.type', TagType::Values->value);

        $id = (int) $created->json('data.id');

        $this->postJson('/api/admin/tags', [
            'name' => 'هدف‌گرا',
            'type' => TagType::Values->value,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminTagDuplicateName->value);

        $this->putJson("/api/admin/tags/{$id}", [
            'name' => 'هدفمند',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'هدفمند');

        $this->assertDatabaseHas('tags', [
            'id' => $id,
            'name' => 'هدفمند',
            'type' => TagType::Values->value,
        ]);
    }

    public function test_delete_unused_ok_but_in_use_blocked(): void
    {
        $this->actingAsAdmin();

        $unused = Tag::query()->create([
            'name' => 'موقت',
            'name_normalized' => 'موقت',
            'type' => TagType::Interests,
        ]);

        $this->deleteJson("/api/admin/tags/{$unused->id}")
            ->assertOk();

        $this->assertFalse(Tag::query()->whereKey($unused->id)->exists());

        $assigned = Tag::query()->create([
            'name' => 'در حال استفاده',
            'name_normalized' => 'در حال استفاده',
            'type' => TagType::Interests,
        ]);
        User::factory()->create()->tags()->attach($assigned->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $this->deleteJson("/api/admin/tags/{$assigned->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminTagInUse->value);
    }

    public function test_merge_moves_assignments_and_collapses_duplicates(): void
    {
        $this->actingAsAdmin();

        $source = Tag::query()->create([
            'name' => 'قدیم',
            'name_normalized' => 'قدیم',
            'type' => TagType::Personality,
        ]);
        $target = Tag::query()->create([
            'name' => 'جدید',
            'name_normalized' => 'جدید',
            'type' => TagType::Personality,
        ]);
        $otherType = Tag::query()->create([
            'name' => 'دیگر',
            'name_normalized' => 'دیگر',
            'type' => TagType::Habits,
        ]);

        $userWithBoth = User::factory()->create();
        $userWithBoth->tags()->attach($source->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $userWithBoth->tags()->attach($target->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);

        $userSourceOnly = User::factory()->create();
        $userSourceOnly->tags()->attach($source->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $this->postJson("/api/admin/tags/{$source->id}/merge", [
            'target_tag_id' => $otherType->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminTagMergeTypeMismatch->value);

        $this->postJson("/api/admin/tags/{$source->id}/merge", [
            'target_tag_id' => $source->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AdminTagMergeSame->value);

        $this->postJson("/api/admin/tags/{$source->id}/merge", [
            'target_tag_id' => $target->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $target->id);

        $this->assertFalse(Tag::query()->whereKey($source->id)->exists());

        $this->assertSame(
            1,
            $userWithBoth->tags()
                ->where('tags.id', $target->id)
                ->wherePivot('assignment_type', TagAssignmentType::Self->value)
                ->count(),
        );

        $this->assertTrue(
            $userSourceOnly->tags()
                ->where('tags.id', $target->id)
                ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
                ->exists(),
        );
    }

    public function test_list_includes_behavior_and_empty_search(): void
    {
        $this->actingAsAdmin();

        Tag::query()->create([
            'name' => 'رفتار تست',
            'name_normalized' => 'رفتار تست',
            'type' => TagType::Behavior,
        ]);

        $this->getJson('/api/admin/tags?type='.TagType::Behavior->value)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', TagType::Behavior->value);

        $this->getJson('/api/admin/tags?search=')
            ->assertOk();
    }

    public function test_list_shows_catalog_row_as_own_tag_alias(): void
    {
        $this->actingAsAdmin();

        Tag::query()->create([
            'name' => 'موی‌ویژهـتستـادمین',
            'name_normalized' => 'موی‌ویژهـتستـادمین',
            'type' => TagType::Appearance,
        ]);

        $this->getJson('/api/admin/tags?search='.urlencode('موی‌ویژهـتستـادمین'))
            ->assertOk()
            ->assertJsonPath('data.0.own_tag.name', 'موی‌ویژهـتستـادمین')
            ->assertJsonPath('data.0.is_active', true);
    }
}
