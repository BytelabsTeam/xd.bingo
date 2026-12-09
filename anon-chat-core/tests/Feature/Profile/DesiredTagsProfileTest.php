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
use Database\Seeders\AiOnboardingStepsSeeder;
use Database\Seeders\OwnTagsSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\Support\CatalogTag;
use Tests\TestCase;

class DesiredTagsProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ProductSettingsSeeder::class, OwnTagsSeeder::class]);
        Cache::flush();
    }

    public function test_own_tags_catalog_default_unchanged_and_desired_relaxes_appearance(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        Sanctum::actingAs($user);

        $self = $this->getJson('/api/own-tags')->assertOk();
        $this->assertArrayNotHasKey('assignment', $self->json());
        $this->assertArrayNotHasKey('partner_gender', $self->json());

        $hairSelf = collect($self->json('groups'))->firstWhere('slug', 'hair');
        $this->assertNotNull($hairSelf);
        $this->assertSame('single', $hairSelf['selection_mode']);
        $this->assertSame(1, $hairSelf['min_selections']);
        $this->assertSame(1, $hairSelf['max_selections']);
        $this->assertTrue($hairSelf['is_required']);

        $desired = $this->getJson('/api/own-tags?assignment=desired')->assertOk()
            ->assertJsonPath('assignment', 'Desired')
            ->assertJsonPath('partner_gender', Gender::Male->value);

        $hairDesired = collect($desired->json('groups'))->firstWhere('slug', 'hair');
        $this->assertNotNull($hairDesired);
        $this->assertSame('multi', $hairDesired['selection_mode']);
        $this->assertSame(0, $hairDesired['min_selections']);
        $this->assertSame(count($hairDesired['tags']), $hairDesired['max_selections']);
        $this->assertFalse($hairDesired['is_required']);

        $this->getJson('/api/own-tags?assignment=nope')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assignment']);
    }

    public function test_get_desired_tags_returns_desired_only_with_sources(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $selfSoft = CatalogTag::make('سلف-تست', TagType::Personality);
        $desiredAi = CatalogTag::make('دیزایر-ای‌آی', TagType::Personality);
        $desiredOwn = CatalogTag::make('دیزایر-یوزر', TagType::Habits);

        $user->tags()->attach($selfSoft->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $user->tags()->attach($desiredAi->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($desiredOwn->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::UserOwn->value,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/profile/desired-tags')
            ->assertOk()
            ->assertJsonPath('partner_gender', Gender::Female->value)
            ->assertJsonPath('max_per_user', null);

        $ids = collect($response->json('desired_tags'))->pluck('id')->all();
        $this->assertContains($desiredAi->id, $ids);
        $this->assertContains($desiredOwn->id, $ids);
        $this->assertNotContains($selfSoft->id, $ids);

        $this->assertTrue(collect($response->json('desired_tags'))->contains(
            fn (array $tag): bool => $tag['id'] === $desiredAi->id
                && $tag['source'] === TagSource::AiOnboarding->value
        ));

        $this->assertEqualsCanonicalizing(
            [$desiredAi->id, $desiredOwn->id],
            $response->json('desired_own_tag_ids'),
        );

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $desiredAi->id,
                'source' => TagSource::AiOnboarding->value,
            ]);
        $profileDesired = collect($this->getJson('/api/profile')->json('desired_tags'));
        $this->assertTrue($profileDesired->contains(
            fn (array $tag): bool => $tag['id'] === $desiredAi->id
                && $tag['source'] === TagSource::AiOnboarding->value
        ));
        $this->assertFalse($profileDesired->contains(
            fn (array $tag): bool => $tag['id'] === $selfSoft->id
        ));
    }

    public function test_put_desired_tags_stamps_user_own_allows_multi_hair_and_leaves_self(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        $selfSoft = CatalogTag::make('سلف-نپاشد', TagType::Personality);
        $aiDesired = CatalogTag::make('دیزایر-حذف', TagType::Lifestyle);
        $keepSoft = CatalogTag::make('دیزایر-نرم', TagType::Values);

        $user->tags()->attach($selfSoft->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $user->tags()->attach($aiDesired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $hairGroup = OwnTagGroup::query()->where('slug', 'hair')->firstOrFail();
        $hairs = OwnTag::query()
            ->where('group_id', $hairGroup->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->take(2)
            ->get();
        $this->assertCount(2, $hairs);

        $beard = OwnTag::query()
            ->whereHas('group', fn ($q) => $q->where('slug', 'beard'))
            ->where('is_active', true)
            ->firstOrFail();

        Sanctum::actingAs($user);

        $ids = array_merge($hairs->pluck('id')->all(), [$beard->id, $keepSoft->id]);

        $response = $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => $ids,
        ])->assertOk();

        $returned = collect($response->json('desired_tags'))->pluck('id')->all();
        foreach ($ids as $id) {
            $this->assertContains($id, $returned);
        }

        foreach ($ids as $id) {
            $this->assertDatabaseHas('tag_user', [
                'user_id' => $user->id,
                'tag_id' => $id,
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => TagSource::UserOwn->value,
            ]);
        }

        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $aiDesired->id,
            'assignment_type' => TagAssignmentType::Desired->value,
        ]);
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $selfSoft->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_put_desired_tags_empty_clears_all_desired(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $desired = CatalogTag::make('پاک-شود', TagType::Interests);
        $user->tags()->attach($desired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        Sanctum::actingAs($user);

        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [],
        ])->assertOk()
            ->assertJsonPath('desired_tags', []);

        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $desired->id,
            'assignment_type' => TagAssignmentType::Desired->value,
        ]);
    }

    public function test_put_desired_rejects_wrong_partner_gender_group_and_behavior(): void
    {
        $male = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $beard = OwnTag::query()
            ->whereHas('group', fn ($q) => $q->where('slug', 'beard'))
            ->where('is_active', true)
            ->firstOrFail();
        $makeup = OwnTag::query()
            ->whereHas('group', fn ($q) => $q->where('slug', 'makeup'))
            ->where('is_active', true)
            ->firstOrFail();
        $behavior = Tag::query()->create([
            'name' => 'رفتار دیزایر تست',
            'name_normalized' => 'رفتار دیزایر تست',
            'type' => TagType::Behavior,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Sanctum::actingAs($male);

        // Male seeker → Female partner: beard not visible, makeup OK
        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [$beard->id],
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileDesiredTagsGroupInvalid->value)
            ->assertJsonPath('params.group', 'beard');

        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [$makeup->id],
        ])->assertOk();

        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [$behavior->id],
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileDesiredTagsInvalid->value);

        $female = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        Sanctum::actingAs($female);

        // Female seeker → Male partner: makeup not visible
        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [$makeup->id],
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::ProfileDesiredTagsGroupInvalid->value)
            ->assertJsonPath('params.group', 'makeup');
    }

    public function test_female_seeker_may_select_beard_for_male_partner(): void
    {
        $female = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        $beard = OwnTag::query()
            ->whereHas('group', fn ($q) => $q->where('slug', 'beard'))
            ->where('is_active', true)
            ->firstOrFail();

        Sanctum::actingAs($female);

        $this->putJson('/api/profile/desired-tags', [
            'desired_own_tag_ids' => [$beard->id],
        ])->assertOk();

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $female->id,
            'tag_id' => $beard->id,
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_desired_tags_require_auth_and_not_on_public_profile(): void
    {
        $this->getJson('/api/profile/desired-tags')->assertUnauthorized();

        $target = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $desired = CatalogTag::make('عمومی-نه', TagType::Personality);
        $target->tags()->attach($desired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::UserOwn->value,
        ]);

        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Female,
        ]);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/profile/'.$target->id)
            ->assertOk()
            ->assertJsonMissingPath('desired_tags');

        $ownTags = collect($this->getJson('/api/profile/'.$target->id)->json('own_tags') ?? []);
        $this->assertFalse($ownTags->contains(fn (array $t): bool => $t['id'] === $desired->id));
    }

    public function test_tag_restart_clears_user_own_desired_but_keeps_user_own_self(): void
    {
        $this->seed([AiOnboardingStepsSeeder::class]);
        AiOnboardingTestSupport::disableDeterministicAppearanceStep();

        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Other,
            'onboarding_tag_restart_used_at' => null,
        ]);
        $selfOwn = CatalogTag::make('سلف-بماند', TagType::Personality);
        $desiredOwn = CatalogTag::make('دیزایر-برود', TagType::Personality);

        $user->tags()->attach($selfOwn->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $user->tags()->attach($desiredOwn->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::UserOwn->value,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/ai-onboarding/restart')->assertOk();

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $selfOwn->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $desiredOwn->id,
            'assignment_type' => TagAssignmentType::Desired->value,
        ]);
    }
}
