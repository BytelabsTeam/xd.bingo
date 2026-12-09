<?php

namespace Tests\Unit\Services\OwnTags;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\OwnTagGroup;
use App\Models\Tag;
use App\Models\User;
use App\Services\OwnTags\OwnTagAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CatalogTag;
use Tests\TestCase;

class OwnTagAssignmentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\OwnTagsSeeder::class);
    }

    public function test_sync_self_user_own_does_not_clear_desired(): void
    {
        OwnTagGroup::query()->update(['is_required' => false]);

        $user = User::factory()->create(['gender' => Gender::Other]);
        $selfPick = CatalogTag::make('ورزشی', TagType::Interests);
        $desired = CatalogTag::make('آرام', TagType::Personality);

        $user->tags()->attach($desired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($selfPick->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        app(OwnTagAssignmentService::class)->syncForUser($user, [$selfPick->id]);

        $this->assertTrue(
            $user->tags()
                ->whereKey($desired->id)
                ->wherePivot('assignment_type', TagAssignmentType::Desired->value)
                ->exists(),
        );
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $selfPick->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_sync_for_user_deletes_omitted_ai_self_and_stamps_kept(): void
    {
        OwnTagGroup::query()->update(['is_required' => false]);

        $user = User::factory()->create(['gender' => Gender::Other]);
        $keep = CatalogTag::make('نگه', TagType::Lifestyle);
        $drop = CatalogTag::make('حذف', TagType::Habits);

        $user->tags()->attach($keep->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($drop->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboardingCrossTopic->value,
        ]);

        app(OwnTagAssignmentService::class)->syncForUser($user, [$keep->id]);

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $keep->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $drop->id,
        ]);
    }

    public function test_sync_for_user_does_not_touch_behavior_self(): void
    {
        OwnTagGroup::query()->update(['is_required' => false]);

        $user = User::factory()->create(['gender' => Gender::Other]);
        $soft = CatalogTag::make('نرم', TagType::Values);
        $behavior = Tag::query()->create([
            'name' => 'رفتار واحد',
            'name_normalized' => 'رفتار واحد',
            'type' => TagType::Behavior,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $user->tags()->attach($behavior->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::BehaviorSynthesis->value,
        ]);

        app(OwnTagAssignmentService::class)->syncForUser($user, [$soft->id]);

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $behavior->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::BehaviorSynthesis->value,
        ]);
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $soft->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_sync_appearance_for_user_preserves_soft_ai_self(): void
    {
        OwnTagGroup::query()->update(['is_required' => false]);

        $user = User::factory()->create(['gender' => Gender::Other]);
        $soft = CatalogTag::make('نرم ای‌آی', TagType::Personality);

        $hairGroup = OwnTagGroup::query()->where('slug', 'hair')->firstOrFail();
        $appearances = \App\Models\OwnTag::query()
            ->where('group_id', $hairGroup->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->take(2)
            ->get();
        $this->assertCount(2, $appearances);
        $oldAppearance = $appearances[0];
        $newAppearance = $appearances[1];

        $user->tags()->attach($soft->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($oldAppearance->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);

        app(OwnTagAssignmentService::class)->syncAppearanceForUser($user, [$newAppearance->id]);

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $soft->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $oldAppearance->id,
        ]);
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $newAppearance->id,
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
    }

    public function test_sync_desired_for_user_stamps_user_own_and_does_not_clear_self(): void
    {
        OwnTagGroup::query()->update(['is_required' => false]);

        $user = User::factory()->create(['gender' => Gender::Female]);
        $selfPick = CatalogTag::make('سلف-بماند-واحد', TagType::Interests);
        $keepDesired = CatalogTag::make('دیزایر-نگه', TagType::Personality);
        $dropDesired = CatalogTag::make('دیزایر-حذف', TagType::Habits);

        $user->tags()->attach($selfPick->id, [
            'assignment_type' => TagAssignmentType::Self->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $user->tags()->attach($keepDesired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);
        $user->tags()->attach($dropDesired->id, [
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::AiOnboarding->value,
        ]);

        $hairGroup = OwnTagGroup::query()->where('slug', 'hair')->firstOrFail();
        $hairs = \App\Models\OwnTag::query()
            ->where('group_id', $hairGroup->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->take(2)
            ->pluck('id')
            ->all();
        $this->assertCount(2, $hairs);

        app(OwnTagAssignmentService::class)->syncDesiredForUser(
            $user,
            array_merge($hairs, [$keepDesired->id]),
        );

        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $selfPick->id,
            'assignment_type' => TagAssignmentType::Self->value,
        ]);
        $this->assertDatabaseHas('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $keepDesired->id,
            'assignment_type' => TagAssignmentType::Desired->value,
            'source' => TagSource::UserOwn->value,
        ]);
        $this->assertDatabaseMissing('tag_user', [
            'user_id' => $user->id,
            'tag_id' => $dropDesired->id,
        ]);
        foreach ($hairs as $hairId) {
            $this->assertDatabaseHas('tag_user', [
                'user_id' => $user->id,
                'tag_id' => $hairId,
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => TagSource::UserOwn->value,
            ]);
        }
    }

    public function test_sync_desired_rejects_makeup_when_partner_is_male(): void
    {
        $user = User::factory()->create(['gender' => Gender::Female]);
        $makeup = \App\Models\OwnTag::query()
            ->whereHas('group', fn ($q) => $q->where('slug', 'makeup'))
            ->where('is_active', true)
            ->firstOrFail();

        $this->expectException(\App\Exceptions\BusinessRuleException::class);

        app(OwnTagAssignmentService::class)->syncDesiredForUser($user, [$makeup->id]);
    }
}
