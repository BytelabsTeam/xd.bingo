<?php

namespace Tests\Feature\Profile;

use App\Enums\Drinking;
use App\Enums\Education;
use App\Enums\Exercise;
use App\Enums\Gender;
use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\ProductSettingKey;
use App\Enums\Smoking;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\Support\AiOnboardingTestSupport;
use Tests\Support\CatalogTag;
use Tests\TestCase;

class ProfileCompletionTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        OwnTagGroup::query()->update(['is_required' => false]);
        Cache::flush();

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiOnboardingPhotoAnalysisEnabled->value => false,
        ]);
    }

    public function test_complete_onboarding_does_not_set_profile_completed_or_grant_reward(): void
    {
        $user = User::factory()->withWallet(0)->create([
            'onboarding_completed' => false,
            'gender' => Gender::Male,
        ]);
        AiOnboardingTestSupport::fulfillRequirements($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/profile/complete-onboarding')->assertOk();

        $user->refresh();
        $this->assertTrue($user->onboarding_completed);
        $this->assertFalse($user->profile_completed);
        $this->assertSame(0, $this->rewardPlanDays($user, 'profile_completion'));
    }

    public function test_meeting_all_v2_requirements_sets_profile_completed_without_reward(): void
    {
        $user = User::factory()->withWallet(0)->create([
            'onboarding_completed' => true,
            'profile_completed' => false,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))
            ->assertOk()
            ->assertJsonPath('profile_completed', true)
            ->assertJsonPath('profile_completion_version', 2);

        $user->refresh();
        $this->assertTrue($user->profile_completed);
        $this->assertSame(2, $user->profile_completion_version);
        $this->assertSame(0, $this->rewardPlanDays($user, 'profile_completion'));
    }

    public function test_partial_height_and_one_tag_does_not_complete_profile(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'profile_completed' => false,
        ]);
        $ownTag = CatalogTag::make('ورزشی', TagType::Interests);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'height' => 178,
            'own_tag_ids' => [$ownTag->id],
        ])->assertOk()
            ->assertJsonPath('profile_completed', false);

        $this->assertFalse($user->fresh()->profile_completed);
    }

    public function test_missing_bio_keeps_profile_incomplete(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $payload = $this->completeProfilePayload($tagIds);
        unset($payload['bio']);

        $this->putJson('/api/profile', $payload)
            ->assertOk()
            ->assertJsonPath('profile_completed', false);
    }

    public function test_missing_one_more_info_field_keeps_profile_incomplete(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $payload = $this->completeProfilePayload($tagIds);
        unset($payload['smoking']);

        $this->putJson('/api/profile', $payload)
            ->assertOk()
            ->assertJsonPath('profile_completed', false);
    }

    public function test_missing_one_self_tag_type_keeps_profile_incomplete(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        array_pop($tagIds);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))
            ->assertOk()
            ->assertJsonPath('profile_completed', false);
    }

    public function test_desired_only_tags_do_not_satisfy_self_type_coverage(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
            'bio' => 'About me',
            'height' => 180,
        ]);
        $this->addPrimaryPhoto($user);
        $user->moreInfo()->create([
            'job' => 'مهندس',
            'education' => Education::UndergraduateDegree,
            'field_of_study' => 'کامپیوتر',
            'exercise' => Exercise::Sometimes,
            'drinking' => Drinking::Never,
            'smoking' => Smoking::Never,
        ]);

        foreach (TagType::collectableCases() as $type) {
            $tag = $this->makeCatalogTagForType($type);
            $user->tags()->syncWithoutDetaching([
                $tag->id => [
                    'assignment_type' => TagAssignmentType::Desired->value,
                    'source' => TagSource::UserOwn->value,
                ],
            ]);
        }

        app(\App\Services\Profile\ProfileCompletionService::class)->sync($user->fresh([
            'ownTags',
            'moreInfo',
            'profilePhotos',
            'tags',
        ]));

        $this->assertFalse($user->fresh()->profile_completed);
    }

    public function test_missing_primary_photo_keeps_profile_incomplete(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/secondary-{$user->id}.jpg",
            'sort_order' => 0,
            'is_primary' => false,
            'face_detected' => true,
        ]);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))
            ->assertOk()
            ->assertJsonPath('profile_completed', false);
    }

    public function test_set_primary_photo_can_flip_profile_completed(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $photo = UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/pending-{$user->id}.jpg",
            'sort_order' => 0,
            'is_primary' => false,
            'face_detected' => true,
        ]);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))
            ->assertOk()
            ->assertJsonPath('profile_completed', false);

        app(ProfilePhotoService::class)->setPrimary($user, $photo);

        $user->refresh();
        $this->assertTrue($user->profile_completed);
        $this->assertSame(2, $user->profile_completion_version);
        $this->assertSame(0, $this->rewardPlanDays($user, 'profile_completion'));
    }

    public function test_clearing_required_field_sets_profile_completed_false_without_clawback(): void
    {
        $user = User::factory()->withWallet(0)->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))->assertOk()
            ->assertJsonPath('profile_completed', true);

        $this->putJson('/api/profile', ['own_tag_ids' => []])
            ->assertOk()
            ->assertJsonPath('profile_completed', false);

        $user->refresh();
        $this->assertFalse($user->profile_completed);
        $this->assertSame(2, $user->profile_completion_version);
        $this->assertSame(0, $this->rewardPlanDays($user, 'profile_completion'));
    }

    public function test_meeting_same_version_again_does_not_grant_reward(): void
    {
        $user = User::factory()->withWallet(0)->create([
            'onboarding_completed' => true,
            'gender' => Gender::Male,
        ]);
        $this->addPrimaryPhoto($user);
        $tagIds = $this->makeSelfTagIdsPerCollectableType();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', $this->completeProfilePayload($tagIds))->assertOk();
        $this->putJson('/api/profile', [
            'bio' => 'Updated bio text',
            'own_tag_ids' => $tagIds,
        ])->assertOk()
            ->assertJsonPath('profile_completed', true);

        $this->assertSame(0, $this->rewardPlanDays($user->fresh(), 'profile_completion'));
        $this->assertSame(2, $user->fresh()->profile_completion_version);
    }

    public function test_account_me_and_profile_expose_profile_completed_fields(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'profile_completed' => true,
            'profile_completion_version' => 2,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')->assertOk()
            ->assertJsonPath('onboarding_completed', true)
            ->assertJsonPath('profile_completed', true)
            ->assertJsonPath('profile_completion_version', 2);

        $this->getJson('/api/profile')->assertOk()
            ->assertJsonPath('profile_completed', true)
            ->assertJsonPath('profile_completion_version', 2);
    }

    public function test_profile_update_cannot_set_onboarding_completed(): void
    {
        $user = User::factory()->create(['onboarding_completed' => false]);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', ['onboarding_completed' => true])
            ->assertOk();

        $this->assertFalse($user->fresh()->onboarding_completed);
    }

    /**
     * @param  list<int>  $tagIds
     * @return array<string, mixed>
     */
    private function completeProfilePayload(array $tagIds): array
    {
        return [
            'bio' => 'A short bio about me',
            'height' => 178,
            'own_tag_ids' => $tagIds,
            'job' => 'مهندس نرم‌افزار',
            'education' => Education::UndergraduateDegree->value,
            'field_of_study' => 'کامپیوتر',
            'exercise' => Exercise::Sometimes->value,
            'drinking' => Drinking::Never->value,
            'smoking' => Smoking::Never->value,
        ];
    }

    /** @return list<int> */
    private function makeSelfTagIdsPerCollectableType(): array
    {
        $ids = [];
        foreach (TagType::collectableCases() as $type) {
            $ids[] = $this->makeCatalogTagForType($type)->id;
        }

        return $ids;
    }

    private function makeCatalogTagForType(TagType $type): OwnTag
    {
        if ($type !== TagType::Appearance) {
            return CatalogTag::make($type->value.'-tag', $type);
        }

        $group = OwnTagGroup::query()->create([
            'slug' => 'appearance-body-'.uniqid(),
            'name' => 'Body',
            'category' => TagType::Appearance,
            'selection_mode' => OwnTagGroupSelectionMode::Multi,
            'min_selections' => 0,
            'max_selections' => 5,
            'is_required' => false,
            'sort_order' => 0,
        ]);

        return OwnTag::query()->create([
            'name' => 'ظاهر تست',
            'name_normalized' => 'ظاهر تست',
            'type' => TagType::Appearance,
            'group_id' => $group->id,
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }

    private function addPrimaryPhoto(User $user): UserProfilePhoto
    {
        return UserProfilePhoto::query()->create([
            'user_id' => $user->id,
            'storage_path' => "profile-photos/primary-{$user->id}.jpg",
            'sort_order' => 0,
            'is_primary' => true,
            'face_detected' => true,
        ]);
    }
}
