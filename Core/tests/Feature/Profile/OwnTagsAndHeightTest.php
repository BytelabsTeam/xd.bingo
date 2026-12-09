<?php

namespace Tests\Feature\Profile;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\Tag;
use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\OwnTagsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OwnTagsAndHeightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, OwnTagsSeeder::class]);
        Cache::flush();
    }

    public function test_profile_can_update_height_and_own_tags(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $ownTag = $this->makeOwnTag('ورزشی', TagType::Interests);
        $appearanceIds = $this->validAppearanceOwnTagIds(Gender::Other);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'height' => 178,
            'own_tag_ids' => array_merge($appearanceIds, [$ownTag->id]),
        ])->assertOk()
            ->assertJsonPath('height', 178)
            ->assertJsonMissingPath('tags');

        $user->refresh();
        $this->assertSame(178, $user->height);
        $this->assertTrue($user->ownTags()->where('tags.id', $ownTag->id)->exists());
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $ownTag->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_put_profile_stamps_ai_self_as_user_own_and_omitting_deletes_it(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $ownTag = $this->makeOwnTag('مهربان-یوزراون-تست', TagType::Personality);
        $appearanceIds = $this->validAppearanceOwnTagIds(Gender::Other);

        $user->tags()->attach($ownTag->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/profile', [
            'own_tag_ids' => array_merge($appearanceIds, [$ownTag->id]),
        ])->assertOk();

        $this->assertTrue(collect($response->json('own_tags'))->contains(
            fn (array $tag): bool => $tag['id'] === $ownTag->id && $tag['source'] === TagSource::UserOwn->value
        ));

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $ownTag->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);

        $this->putJson('/api/profile', [
            'own_tag_ids' => $appearanceIds,
        ])->assertOk();

        $this->assertFalse($user->ownTags()->where('tags.id', $ownTag->id)->exists());
        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $ownTag->id,
            'assignment_type' => TagAssignmentType::Self->value,
        ]);
    }

    public function test_get_profile_includes_ai_self_own_tags_with_source(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $aiSoft = $this->makeOwnTag('ماجراجو-پروفایل-تست', TagType::Personality);
        $behavior = Tag::query()->create([
            'name' => 'رفتار تست پروفایل',
            'name_normalized' => 'رفتار تست پروفایل',
            'type' => TagType::Behavior,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $desired = $this->makeOwnTag('آرام-دیزایر-تست', TagType::Personality);

        $user->tags()->attach($aiSoft->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($behavior->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::BehaviorSynthesis->value,
        ]);
        $user->tags()->attach($desired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/profile')->assertOk()
            ->assertJsonMissingPath('tags');

        $ownTags = collect($response->json('own_tags'));
        $this->assertTrue($ownTags->contains(
            fn (array $tag): bool => $tag['id'] === $aiSoft->id && $tag['source'] === TagSource::AiOnboarding->value
        ));
        $this->assertFalse($ownTags->contains(fn (array $tag): bool => $tag['id'] === $behavior->id));
        $this->assertFalse($ownTags->contains(fn (array $tag): bool => $tag['id'] === $desired->id));
    }

    public function test_put_profile_does_not_touch_desired_or_behavior(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $appearanceIds = $this->validAppearanceOwnTagIds(Gender::Other);
        $desired = $this->makeOwnTag('صبور-دیزایر-تست', TagType::Values);
        $behavior = Tag::query()->create([
            'name' => 'رفتار پروفایل تست',
            'name_normalized' => 'رفتار پروفایل تست',
            'type' => TagType::Behavior,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $user->tags()->attach($desired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($behavior->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::BehaviorSynthesis->value,
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'own_tag_ids' => $appearanceIds,
        ])->assertOk();

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $desired->id,
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $behavior->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::BehaviorSynthesis->value,
        ]);
    }

    public function test_own_tags_have_no_global_selection_cap(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $a = $this->makeOwnTag('A', TagType::Interests);
        $b = $this->makeOwnTag('B', TagType::Interests);
        $c = $this->makeOwnTag('C', TagType::Interests);
        $appearanceIds = $this->validAppearanceOwnTagIds(Gender::Other);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'own_tag_ids' => array_merge($appearanceIds, [$a->id, $b->id, $c->id]),
        ])->assertOk();

        $user->refresh();
        $this->assertTrue($user->ownTags()->where('tags.id', $a->id)->exists());
        $this->assertTrue($user->ownTags()->where('tags.id', $b->id)->exists());
        $this->assertTrue($user->ownTags()->where('tags.id', $c->id)->exists());
    }

    public function test_own_tags_catalog_lists_active_only(): void
    {
        $active = $this->makeOwnTag('فعال', TagType::Lifestyle, true);
        $this->makeOwnTag('غیرفعال', TagType::Lifestyle, false);
        $user = User::factory()->create(['onboarding_completed' => true]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/own-tags')->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($active->id, $ids);
        $this->assertNotContains(
            OwnTag::query()->where('name', 'غیرفعال')->value('id'),
            $ids,
        );
        $this->assertNull($response->json('max_per_user'));
        $this->assertNotEmpty($response->json('groups'));
        $this->assertSame('height', $response->json('groups.0.slug'));
        $activeRow = collect($response->json('data'))->firstWhere('id', $active->id);
        $this->assertNotNull($activeRow);
        $this->assertArrayHasKey('source', $activeRow);
        $this->assertNull($activeRow['source']);
    }

    public function test_public_profile_includes_height(): void
    {
        $viewer = User::factory()->create(['onboarding_completed' => true]);
        $target = User::factory()->create([
            'onboarding_completed' => true,
            'height' => 165,
            'display_name' => 'Target',
        ]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/profile/'.$target->id)
            ->assertOk()
            ->assertJsonPath('height', 165);
    }

    public function test_appearance_group_validation_rejects_missing_and_overflow(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $appearanceIds = $this->validAppearanceOwnTagIds(Gender::Male);
        $hairGroup = OwnTagGroup::query()->where('slug', 'hair')->firstOrFail();
        $extraHair = OwnTag::query()
            ->where('group_id', $hairGroup->id)
            ->where('is_active', true)
            ->whereNotIn('id', $appearanceIds)
            ->firstOrFail();

        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'own_tag_ids' => [],
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileOwnTagsGroupInvalid->value);

        $this->putJson('/api/profile', [
            'own_tag_ids' => array_merge($appearanceIds, [$extraHair->id]),
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileOwnTagsGroupInvalid->value)
            ->assertJsonPath('params.group', 'hair');

        $this->putJson('/api/profile', [
            'own_tag_ids' => $appearanceIds,
        ])->assertOk();
    }

    public function test_gender_specific_groups_beard_and_makeup(): void
    {
        $male = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $female = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);

        $maleIds = $this->validAppearanceOwnTagIds(Gender::Male);
        $femaleIds = $this->validAppearanceOwnTagIds(Gender::Female);
        $makeupTag = OwnTag::query()
            ->where('name', 'آرایش ملایم')
            ->where('is_active', true)
            ->firstOrFail();

        Sanctum::actingAs($male);
        $this->putJson('/api/profile', [
            'own_tag_ids' => array_merge($maleIds, [$makeupTag->id]),
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileOwnTagsGroupInvalid->value)
            ->assertJsonPath('params.group', 'makeup');

        Sanctum::actingAs($female);
        $this->putJson('/api/profile', [
            'own_tag_ids' => $femaleIds,
        ])->assertOk();
    }

    public function test_legacy_conflicting_assignments_remain_until_save(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
        ]);
        $hairGroup = OwnTagGroup::query()->where('slug', 'hair')->firstOrFail();
        $hairs = OwnTag::query()
            ->where('group_id', $hairGroup->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->take(2)
            ->get();
        $this->assertCount(2, $hairs);

        $user->ownTags()->sync($hairs->mapWithKeys(fn ($tag) => [$tag->id => [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]])->all());

        Sanctum::actingAs($user);
        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonCount(2, 'own_tags');

        $this->putJson('/api/profile', [
            'own_tag_ids' => $hairs->pluck('id')->all(),
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileOwnTagsGroupInvalid->value);
    }

    /** @return list<int> */
    private function validAppearanceOwnTagIds(Gender $gender): array
    {
        $ids = [];
        $groups = OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->where('is_required', true)
            ->orderBy('sort_order')
            ->get();

        foreach ($groups as $group) {
            if (! $group->isVisibleTo($gender)) {
                continue;
            }

            $picked = OwnTag::query()
                ->where('group_id', $group->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->limit($group->min_selections)
                ->pluck('id')
                ->all();

            $this->assertCount(
                $group->min_selections,
                $picked,
                "Missing active tags for group {$group->slug}",
            );
            $ids = array_merge($ids, $picked);
        }

        return $ids;
    }

    private function makeOwnTag(string $name, TagType $category, bool $active = true): OwnTag
    {
        return \Tests\Support\CatalogTag::make($name, $category, $active);
    }
}
